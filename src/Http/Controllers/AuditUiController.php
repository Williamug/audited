<?php

namespace Williamug\Audited\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Williamug\Audited\Models\AuditLog;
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

    private function changes(AuditLog $log): array
    {
        $old = $log->old_values ?? [];
        $new = $log->new_values ?? [];

        return collect(array_keys($old + $new))->map(fn ($field) => [
            'field'  => (string) $field,
            'before' => ValueFormatter::format($old[$field] ?? null),
            'after'  => ValueFormatter::format($new[$field] ?? null),
        ])->all();
    }
}
