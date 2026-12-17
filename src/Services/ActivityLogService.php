<?php

namespace Williamug\Audited\Services;

use Illuminate\Contracts\Database\Eloquent\Castable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Request;
use Williamug\Audited\Contracts\Causer;
use Williamug\Audited\Enums\AuditAction;
use Williamug\Audited\Jobs\WriteAuditLog;

class ActivityLogService
{
    /** Stored in place of any value held in an encrypted attribute. */
    public const ENCRYPTED_MARKER = '[encrypted]';

    /**
     * Record an activity in the audit log.
     *
     * @param  AuditAction|string        $action      A package enum value or a plain string
     *                                                 for app-specific actions not in the enum.
     * @param  string                    $module      The module name, e.g. 'Staff', 'Billing'.
     * @param  string                    $description Human-readable summary of what happened.
     * @param  array<string,mixed>|null  $oldValues   State before the change.
     * @param  array<string,mixed>|null  $newValues   State after the change.
     * @param  object|null               $causer      The actor responsible for this action.
     *                                                Accepts an Eloquent user model (same
     *                                                as before), a {@see Causer} implementor
     *                                                for system-initiated actions (jobs,
     *                                                commands), or null to fall back to
     *                                                auth()->user().
     * @param  Model|null                $subject     The Eloquent model being acted on.
     *                                                Populated automatically by the Auditable
     *                                                trait; pass explicitly for manual logs
     *                                                tied to a specific record.
     * @param  array<string,mixed>|null  $tags        Arbitrary key-value metadata to attach
     *                                                to the log entry (e.g. batch IDs, import
     *                                                sources, workflow step names).
     */
    public static function log(
        AuditAction|string $action,
        string $module,
        string $description,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?object $causer = null,
        ?Model $subject = null,
        ?array $tags = null,
    ): void {
        $resolved   = self::resolveCauser($causer);
        $modelClass = config('audit.model');

        $data = [
            'user_id'      => $resolved['user_id'],
            'user_name'    => $resolved['user_name'],
            'user_level'   => $resolved['user_level'],
            'causer_type'  => $resolved['causer_type'],
            'platform'     => self::detectPlatform(),
            'action'       => $action instanceof AuditAction ? $action->value : $action,
            'module'       => $module,
            'description'  => $description,
            'tags'         => $tags,
            'old_values'   => $oldValues ? self::sanitize($oldValues) : null,
            'new_values'   => $newValues ? self::sanitize($newValues) : null,
            'ip_address'   => Request::ip(),
            'user_agent'   => Request::userAgent(),
            'url'          => self::resolveUrl(),
            'http_method'  => self::resolveHttpMethod(),
            'route_name'   => self::resolveRouteName(),
            'auth_guard'   => self::resolveAuthGuard($resolved['user']),
            'subject_type' => $subject ? get_class($subject) : null,
            'subject_id'   => $subject?->getKey(),
            'request_id'   => self::resolveRequestId(),
            ...($modelClass::extraColumns()),
        ];

        self::write($modelClass, $data);
    }

    /**
     * Log a model creation event.
     * Stores all model attributes as new_values.
     */
    public static function logCreated(Model $model, string $module): void
    {
        if (self::isModelAuditingDisabled($model)) {
            return;
        }

        self::log(
            AuditAction::Create,
            $module,
            'Created ' . self::resolveLabel($model),
            null,
            self::prepareValues($model, $model->getAttributes()),
            subject: $model,
        );
    }

    /**
     * Log a model update event.
     * Stores only the changed fields to keep the log focused.
     * Silently skips if nothing actually changed or if a restore is in progress.
     */
    public static function logUpdated(Model $model, string $module): void
    {
        if (self::isModelAuditingDisabled($model)) {
            return;
        }

        if (! empty($model->auditingRestore)) {
            return;
        }

        $dirty = $model->getDirty();

        if (empty($dirty)) {
            return;
        }

        $old = self::originalValues($model, array_keys($dirty));

        self::log(
            AuditAction::Update,
            $module,
            'Updated ' . self::resolveLabel($model),
            self::prepareValues($model, $old),
            self::prepareValues($model, $dirty),
            subject: $model,
        );
    }

    /**
     * Log a model deletion event.
     * Stores the full model snapshot as old_values so the record
     * can be reconstructed from the audit log if needed.
     */
    public static function logDeleted(Model $model, string $module): void
    {
        if (self::isModelAuditingDisabled($model)) {
            return;
        }

        self::log(
            AuditAction::Delete,
            $module,
            'Deleted ' . self::resolveLabel($model),
            self::prepareValues($model, $model->getAttributes()),
            null,
            subject: $model,
        );
    }

    /**
     * Log a soft-deleted model being restored.
     */
    public static function logRestored(Model $model, string $module): void
    {
        if (self::isModelAuditingDisabled($model)) {
            return;
        }

        self::log(
            AuditAction::Restore,
            $module,
            'Restored ' . self::resolveLabel($model),
            null,
            self::prepareValues($model, $model->getAttributes()),
            subject: $model,
        );
    }

    /**
     * Log a model being permanently deleted (force delete).
     */
    public static function logForceDeleted(Model $model, string $module): void
    {
        if (self::isModelAuditingDisabled($model)) {
            return;
        }

        self::log(
            AuditAction::ForceDelete,
            $module,
            'Permanently deleted ' . self::resolveLabel($model),
            self::prepareValues($model, $model->getAttributes()),
            null,
            subject: $model,
        );
    }

    /**
     * Log a BelongsToMany pivot change (attach, detach, or pivot attribute update).
     *
     * Only fires when the parent model declares an $auditRelationships array
     * containing the relationship name — making pivot auditing strictly opt-in.
     */
    public static function logPivotChanged(
        Model $model,
        string $relationName,
        string $event,
        array $ids,
        string $module,
    ): void {
        if (self::isModelAuditingDisabled($model)) {
            return;
        }

        if (! self::shouldAuditRelationship($model, $relationName)) {
            return;
        }

        if (empty($ids)) {
            return;
        }

        [$oldValues, $newValues, $description] = match ($event) {
            'attached' => [
                null,
                [$relationName => array_values($ids)],
                'Attached ' . $relationName . ' to ' . self::resolveLabel($model),
            ],
            'detached' => [
                [$relationName => array_values($ids)],
                null,
                'Detached ' . $relationName . ' from ' . self::resolveLabel($model),
            ],
            default => [
                null,
                [$relationName => array_values($ids)],
                'Updated ' . $relationName . ' pivot for ' . self::resolveLabel($model),
            ],
        };

        self::log(
            AuditAction::Update,
            $module,
            $description,
            $oldValues,
            $newValues,
            subject: $model,
        );
    }

    /**
     * Dispatch a queued job or write directly, wrapped in the silent-failure guard.
     */
    private static function write(string $modelClass, array $data): void
    {
        $queue = config('audit.queue', false);

        try {
            if ($queue !== false) {
                $job = new WriteAuditLog($modelClass, $data);
                dispatch(is_string($queue) ? $job->onQueue($queue) : $job);
                return;
            }

            $modelClass::create($data);
        } catch (\Throwable $e) {
            if (! config('audit.silent_failures', false)) {
                throw $e;
            }
            logger()->error('Audit log write failed: ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * Resolve a human-readable label for the model.
     *
     * If the model defines auditLabel(), that is used.
     * Otherwise falls back to "ClassName #primaryKey".
     */
    private static function resolveLabel(Model $model): string
    {
        if (method_exists($model, 'auditLabel')) {
            return $model->auditLabel();
        }

        return class_basename($model) . ' #' . $model->getKey();
    }

    /**
     * Strip global sensitive fields (from config) before writing to the log.
     *
     * @param  array<string,mixed> $values
     * @return array<string,mixed>
     */
    private static function sanitize(array $values): array
    {
        return array_diff_key($values, array_flip(config('audit.sensitive_fields', [])));
    }

    /**
     * Strip any model-level excluded fields (from $auditExclude property).
     *
     * @param  array<string,mixed> $values
     * @return array<string,mixed>
     */
    private static function filterExcluded(Model $model, array $values): array
    {
        return array_diff_key($values, array_flip(self::modelList($model, 'auditExclude')));
    }

    /**
     * Read a list declared on the model (e.g. $auditExclude) whatever its
     * visibility. A plain property read from here would hit Eloquent's __get()
     * and return null for protected properties.
     *
     * @return array<int,string>
     */
    private static function modelList(Model $model, string $property): array
    {
        if (! property_exists($model, $property)) {
            return [];
        }

        return (fn () => $this->{$property} ?? [])->call($model);
    }

    /**
     * Apply every storage rule to a set of model attributes.
     *
     * @param  array<string,mixed> $values
     * @return array<string,mixed>
     */
    private static function prepareValues(Model $model, array $values): array
    {
        return self::sanitize(self::redactEncrypted($model, self::filterExcluded($model, $values)));
    }

    /**
     * Read the pre-change values of the given attributes.
     *
     * getOriginal() runs accessors and custom casts, which may decrypt or
     * otherwise expose a value. Those attributes are read raw instead, which is
     * also the form in which the new value is recorded.
     *
     * @param  array<int,string>   $keys
     * @return array<string,mixed>
     */
    private static function originalValues(Model $model, array $keys): array
    {
        $raw    = array_intersect_key($model->getRawOriginal(), array_flip($keys));
        $values = [];

        foreach ($raw as $key => $value) {
            $values[$key] = self::isTransformedOnRead($model, $key) || self::isEncrypted($model, $key)
                ? $value
                : $model->getOriginal($key);
        }

        return $values;
    }

    private static function isTransformedOnRead(Model $model, string $key): bool
    {
        if ($model->hasGetMutator($key) || $model->hasAttributeGetMutator($key)) {
            return true;
        }

        $cast = self::castClass($model, $key);

        return is_subclass_of($cast, CastsAttributes::class) || is_subclass_of($cast, Castable::class);
    }

    /**
     * Whether the attribute uses one of Laravel's encrypted casts.
     */
    public static function isEncrypted(Model $model, string $key): bool
    {
        $cast = self::castClass($model, $key);

        return strtolower($cast) === 'encrypted' || str_starts_with(class_basename($cast), 'AsEncrypted');
    }

    /**
     * The attribute's cast without its arguments ('encrypted:array' → 'encrypted').
     */
    private static function castClass(Model $model, string $key): string
    {
        $cast = $model->getCasts()[$key] ?? '';

        return is_string($cast) ? explode(':', $cast, 2)[0] : '';
    }

    /**
     * Replace encrypted attributes with a marker, so the log shows that the
     * field changed without holding its value. Null is kept as null.
     *
     * @param  array<string,mixed> $values
     * @return array<string,mixed>
     */
    private static function redactEncrypted(Model $model, array $values): array
    {
        foreach ($values as $key => $value) {
            if ($value !== null && self::isEncrypted($model, $key)) {
                $values[$key] = self::ENCRYPTED_MARKER;
            }
        }

        return $values;
    }

    /**
     * Detect the platform context: 'cli', 'mobile' (JSON/API), or 'web'.
     */
    private static function detectPlatform(): string
    {
        if (app()->runningInConsole()) {
            return 'cli';
        }

        return Request::expectsJson() ? 'mobile' : 'web';
    }

    /**
     * Resolve causer data from the provided actor.
     *
     * Returns an array with user_id, user_name, user_level, causer_type, and the
     * raw user object (null for non-user causers) used by resolveAuthGuard().
     *
     * - Causer implementor (job, command, system) → causer_type from getCauserType(),
     *   user_id is null, no guard lookup.
     * - Eloquent model or null (falls back to auth()->user()) → causer_type 'user',
     *   user_id from getKey().
     * - No actor and no auth session → all null.
     *
     * @return array{user_id: int|string|null, user_name: string|null, user_level: string|null, causer_type: string|null, user: object|null}
     */
    private static function resolveCauser(?object $causer): array
    {
        if ($causer instanceof Causer) {
            return [
                'user_id'     => null,
                'user_name'   => $causer->getCauserName(),
                'user_level'  => null,
                'causer_type' => $causer->getCauserType(),
                'user'        => null,
            ];
        }

        $user = $causer ?? auth()->user();

        return [
            'user_id'     => $user?->getKey(),
            'user_name'   => self::resolveUserName($user),
            'user_level'  => self::resolveUserLevel($user),
            'causer_type' => $user ? 'user' : null,
            'user'        => $user,
        ];
    }

    /**
     * Read the user's display name from the configured field.
     */
    private static function resolveUserName(?object $user): ?string
    {
        if (! $user) {
            return null;
        }

        $field = config('audit.user_name_field', 'name');

        return $user->{$field} ?? null;
    }

    /**
     * Read the optional user level/role field from the authenticated user.
     * Returns null when the field is not configured or the user is a guest.
     */
    private static function resolveUserLevel(?object $user): ?string
    {
        $field = config('audit.user_level_field');

        if (! $field || ! $user) {
            return null;
        }

        return $user->{$field} ?? null;
    }

    /**
     * Return the UUID that identifies the current request or console invocation.
     * All log entries written during the same invocation share this ID.
     */
    private static function resolveRequestId(): ?string
    {
        try {
            return app('audit.request_id');
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Full URL of the current request, null for CLI invocations.
     */
    private static function resolveUrl(): ?string
    {
        if (app()->runningInConsole()) {
            return null;
        }

        return Request::fullUrl();
    }

    /**
     * HTTP verb of the current request (GET, POST, …), null for CLI invocations.
     */
    private static function resolveHttpMethod(): ?string
    {
        if (app()->runningInConsole()) {
            return null;
        }

        return Request::method();
    }

    /**
     * Named route of the current request, null for CLI invocations or unnamed routes.
     */
    private static function resolveRouteName(): ?string
    {
        if (app()->runningInConsole()) {
            return null;
        }

        try {
            return Request::route()?->getName();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The name of the auth guard that authenticated the current user.
     * Iterates configured guards and returns the first one that reports a
     * logged-in user. Returns null when no user is authenticated.
     */
    private static function resolveAuthGuard(?object $user): ?string
    {
        if (! $user) {
            return null;
        }

        foreach (array_keys(config('auth.guards', [])) as $guard) {
            try {
                if (auth()->guard($guard)->check()) {
                    return $guard;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }

    /**
     * Check whether the Auditable trait has suppressed logging for this model class.
     */
    private static function isModelAuditingDisabled(Model $model): bool
    {
        return method_exists($model, 'isAuditingDisabled') && $model::isAuditingDisabled();
    }

    /**
     * Check whether the given relationship name should be audited on the model.
     * Returns true only when $auditRelationships is declared and includes the name.
     */
    private static function shouldAuditRelationship(Model $model, string $relationName): bool
    {
        return in_array($relationName, self::modelList($model, 'auditRelationships'), true);
    }
}
