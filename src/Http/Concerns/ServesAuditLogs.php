<?php

namespace Williamug\Audited\Http\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Williamug\Audited\Models\AuditLog;
use Williamug\Audited\Support\AuditLogQuery;

/**
 * Add to an Inertia controller to get pre-filtered, pre-transformed audit data
 * ready to pass to the Vue AuditLogTable or AuditTimeline components.
 *
 * Usage:
 *
 *   use Williamug\Audited\Http\Concerns\ServesAuditLogs;
 *
 *   class AuditController extends Controller
 *   {
 *       use ServesAuditLogs;
 *
 *       public function index(Request $request)
 *       {
 *           return Inertia::render('Admin/AuditLog', $this->auditLogProps($request));
 *       }
 *   }
 */
trait ServesAuditLogs
{
    protected function auditLogProps(Request $request): array
    {
        $modelClass = config('audit.model', AuditLog::class);
        $query = AuditLogQuery::filtered($request->only(AuditLogQuery::FILTERS));

        $perPage = (int) $request->input('perPage');
        $perPage = $perPage > 0 ? min($perPage, 100) : 15;
        $logs = $query->paginate($perPage)->withQueryString();
        $logs->through(fn ($log) => $this->transformAuditLog($log));

        return [
            'logs'       => $logs,
            'allActions' => $modelClass::distinct()->orderBy('action')->pluck('action')->filter()->values(),
            'allModules' => $modelClass::distinct()->orderBy('module')->pluck('module')->filter()->values(),
            'allLevels'  => $modelClass::distinct()->orderBy('user_level')->pluck('user_level')->filter()->values(),
            'filters'    => $request->only(AuditLogQuery::FILTERS),
        ];
    }

    protected function auditTimelineProps(Request $request, Model $subject, int $perPage = 10): array
    {
        $modelClass = config('audit.model', AuditLog::class);

        $logs = $modelClass::forSubject($subject)
            ->latest()
            ->latest((new $modelClass)->getKeyName())
            ->paginate(min($perPage, 100))
            ->withQueryString();

        $logs->through(fn ($log) => $this->transformAuditLog($log));

        return ['logs' => $logs];
    }

    private function transformAuditLog(object $log): array
    {
        return [
            'id'               => $log->id,
            'action'           => $log->action,
            'action_label'     => $log->action_label,
            'action_badge_color' => $log->action_badge_color,
            'module'           => $log->module,
            'description'      => $log->description,
            'user_name'        => $log->user_name,
            'user_level'       => $log->user_level,
            'causer_type'      => $log->causer_type,
            'platform'         => $log->platform,
            'ip_address'       => $log->ip_address,
            'user_agent'       => $log->user_agent,
            'url'              => $log->url,
            'http_method'      => $log->http_method,
            'route_name'       => $log->route_name,
            'auth_guard'       => $log->auth_guard,
            'request_id'       => $log->request_id,
            'old_values'       => $log->old_values,
            'new_values'       => $log->new_values,
            'tags'             => $log->tags,
            'created_at'       => $log->created_at,
        ];
    }
}
