<?php

namespace Williamug\Audited\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Williamug\Audited\Models\AuditLog;
use Williamug\Audited\Support\AuditAccess;
use Williamug\Audited\Support\AuditLogQuery;
use Williamug\Audited\Support\TimelineLink;
use Williamug\Audited\Support\ValueFormatter;

class AuditUiController extends Controller
{
    public const SCRIPT = __DIR__ . '/../../../resources/dist/audited.js';

    public function script(): BinaryFileResponse
    {
        // The URL carries a content hash, so browsers may keep the file.
        return response()->file(self::SCRIPT, [
            'Content-Type'  => 'text/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age=31536000',
        ]);
    }

    public function page(): View
    {
        AuditAccess::authorizePage();

        return config('audit.ui_layout')
            ? view('audited::page-in-layout', ['layout' => config('audit.ui_layout')])
            : view('audited::page');
    }

    public function logs(Request $request): JsonResponse
    {
        AuditAccess::authorizePage();

        $filters = $request->validate([
            'search'   => 'nullable|string|max:200',
            'action'   => 'nullable|string|max:50',
            'module'   => 'nullable|string|max:80',
            'level'    => 'nullable|string|max:255',
            'platform' => 'nullable|string|max:20',
            'dateFrom' => 'nullable|date_format:Y-m-d',
            'dateTo'   => 'nullable|date_format:Y-m-d',
        ]);

        // No total: counting every match is slow on large log tables.
        $query = AuditLogQuery::filtered($filters);
        $logs  = $query->latest($query->getModel()->getKeyName())->simplePaginate(25);

        return response()->json([
            'entries'  => collect($logs->items())->map(fn ($log) => $this->entry($log, true) + $this->details($log)),
            'has_more' => $logs->hasMorePages(),
        ])->header('Cache-Control', 'no-store, private');
    }

    /** Values for the filter menus, requested once when the table loads. */
    public function filters(): JsonResponse
    {
        AuditAccess::authorizePage();

        $modelClass = config('audit.model', AuditLog::class);
        $values = fn (string $column) => $modelClass::query()
            ->distinct()->orderBy($column)->pluck($column)->filter()->values();

        return response()->json([
            'actions' => $values('action')->map(fn ($action) => [
                'value' => $action,
                'label' => (new AuditLog(['action' => $action]))->action_label,
            ]),
            'modules' => $values('module'),
            'levels'  => $values('user_level'),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function timeline(Request $request): JsonResponse
    {
        abort_unless(TimelineLink::isValid($request), 403);

        $modelClass = config('audit.model', AuditLog::class);
        $showValues = $request->query('values') === '1';

        $logs = $modelClass::query()
            ->where('subject_type', $request->query('type'))
            ->where('subject_id', $request->query('id'))
            ->latest()
            ->latest((new $modelClass)->getKeyName())
            ->simplePaginate((int) $request->query('per'));

        return response()->json([
            'entries'  => collect($logs->items())->map(fn ($log) => $this->entry($log, $showValues)),
            'has_more' => $logs->hasMorePages(),
        ])->header('Cache-Control', 'no-store, private');
    }

    /** Only what the timeline displays; request details such as the IP stay on the server. */
    private function entry(AuditLog $log, bool $showValues): array
    {
        return [
            'id'           => $log->getKey(),
            'action'       => $log->action,
            'action_label' => $log->action_label,
            'module'       => $log->module,
            'description'  => $log->description,
            'actor'        => $log->user_name,
            'actor_type'   => $log->causer_type,
            'created_at'   => $log->created_at?->toIso8601String(),
            'changes'      => $showValues ? $this->changes($log) : [],
        ];
    }

    private function details(AuditLog $log): array
    {
        return [
            'actor_level' => $log->user_level,
            'platform'    => $log->platform,
            'details'     => collect([
                'IP address' => $log->ip_address,
                'Request'    => $log->url ? trim($log->http_method . ' ' . $log->url) : null,
                'Route'      => $log->route_name,
                'Guard'      => $log->auth_guard,
                'User agent' => $log->user_agent,
                'Request ID' => $log->request_id,
            ])->merge(collect($log->tags)->mapWithKeys(
                fn ($value, $key) => ["Tag: {$key}" => ValueFormatter::format($value)],
            ))->filter(fn ($value) => $value !== null && $value !== '')
                ->map(fn ($value, $label) => ['label' => $label, 'value' => $value])->values(),
        ];
    }

    private function changes(AuditLog $log): array
    {
        $old = $log->old_values ?? [];
        $new = $log->new_values ?? [];

        // Still stored, but it changes on every save and says nothing new here.
        unset($old['updated_at'], $new['updated_at']);

        return collect(array_keys($old + $new))->map(fn ($field) => [
            'field'  => (string) $field,
            'before' => ValueFormatter::format($old[$field] ?? null),
            'after'  => ValueFormatter::format($new[$field] ?? null),
        ])->all();
    }
}
