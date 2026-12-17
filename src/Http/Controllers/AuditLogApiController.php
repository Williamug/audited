<?php

namespace Williamug\Audited\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Williamug\Audited\Models\AuditLog;
use Williamug\Audited\Support\AuditAccess;
use Williamug\Audited\Support\AuditLogQuery;

class AuditLogApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        AuditAccess::authorize();

        $modelClass = config('audit.model', AuditLog::class);
        $query = AuditLogQuery::filtered($request->only(AuditLogQuery::FILTERS));

        $perPage = (int) $request->input('perPage');
        $perPage = $perPage > 0 ? min($perPage, 100) : 15;
        $logs = $query->paginate($perPage)->withQueryString();
        $logs->through(fn ($log) => $this->transform($log));

        return response()->json([
            'logs'       => $logs,
            'allActions' => $modelClass::distinct()->orderBy('action')->pluck('action')->filter()->values(),
            'allModules' => $modelClass::distinct()->orderBy('module')->pluck('module')->filter()->values(),
            'allLevels'  => $modelClass::distinct()->orderBy('user_level')->pluck('user_level')->filter()->values(),
        ]);
    }

    public function timeline(Request $request): JsonResponse
    {
        AuditAccess::authorize();

        $modelClass = config('audit.model', AuditLog::class);

        $perPage = (int) $request->input('perPage');
        $perPage = $perPage > 0 ? min($perPage, 100) : 10;

        $logs = $modelClass::query()
            ->where('subject_type', $request->input('subject_type'))
            ->where('subject_id', $request->input('subject_id'))
            ->latest()
            ->latest((new $modelClass)->getKeyName())
            ->paginate($perPage)
            ->withQueryString();

        $logs->through(fn ($log) => $this->transform($log));

        return response()->json(['logs' => $logs]);
    }

    private function transform(object $log): array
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
