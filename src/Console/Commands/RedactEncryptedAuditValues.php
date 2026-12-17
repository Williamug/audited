<?php

namespace Williamug\Audited\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Williamug\Audited\Services\ActivityLogService;

class RedactEncryptedAuditValues extends Command
{
    protected $signature = 'audit:redact-encrypted
                            {--field=* : Extra field names to redact in every entry linked to a model}
                            {--force : Skip the confirmation prompt}
                            {--dry-run : Report affected entries without changing them}';

    protected $description = 'Remove values of encrypted attributes that versions before 3.2.5 stored in audit logs';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if (! $dryRun && ! $this->option('force')
            && ! $this->confirm('This permanently overwrites values in your audit logs. Continue?')) {
            $this->line('Nothing was changed.');
            return self::SUCCESS;
        }

        $logClass = config('audit.model');
        $total    = 0;

        $types = $logClass::query()->withoutGlobalScopes()
            ->whereNotNull('subject_type')->distinct()->pluck('subject_type');

        foreach ($types as $type) {
            $class = Relation::getMorphedModel($type) ?? $type;
            $model = is_subclass_of($class, Model::class) ? new $class : null;

            if ($model === null) {
                $this->warn("{$type}: class not found, so its encrypted fields are unknown. Use --field to name them.");
            }

            $count = $this->redactType($logClass, $type, $model, $dryRun);
            $total += $count;

            if ($count > 0) {
                $this->line("{$type}: {$count} " . ($dryRun ? 'to redact' : 'redacted'));
            }
        }

        $this->info($dryRun
            ? "[dry-run] Would redact {$total} audit log(s)."
            : "Redacted {$total} audit log(s).");

        return self::SUCCESS;
    }

    private function redactType(string $logClass, string $type, ?Model $model, bool $dryRun): int
    {
        $count = 0;

        $logClass::query()->withoutGlobalScopes()
            ->where('subject_type', $type)
            ->chunkById(500, function ($logs) use ($logClass, $model, $dryRun, &$count) {
                foreach ($logs as $log) {
                    $changes = [];

                    foreach (['old_values', 'new_values'] as $column) {
                        $before = $log->{$column};
                        $after  = is_array($before) ? $this->redact($model, $before) : $before;

                        if ($after !== $before) {
                            $changes[$column] = json_encode($after);
                        }
                    }

                    if ($changes === []) {
                        continue;
                    }

                    $count++;

                    if (! $dryRun) {
                        // toBase() skips model events and leaves updated_at alone.
                        $logClass::query()->withoutGlobalScopes()
                            ->whereKey($log->getKey())->toBase()->update($changes);
                    }
                }
            });

        return $count;
    }

    private function redact(?Model $model, array $values): array
    {
        foreach ($values as $key => $value) {
            $isSecret = in_array($key, $this->option('field'), true)
                || ($model !== null && ActivityLogService::isEncrypted($model, (string) $key));

            if ($value !== null && $isSecret) {
                $values[$key] = ActivityLogService::ENCRYPTED_MARKER;
            }
        }

        return $values;
    }
}
