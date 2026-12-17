<?php

namespace Williamug\Audited\Support;

use Illuminate\Database\Eloquent\Builder;
use Williamug\Audited\Models\AuditLog;

class AuditLogQuery
{
    public const FILTERS = ['search', 'action', 'module', 'level', 'platform', 'dateFrom', 'dateTo'];

    /**
     * Newest-first query with the filters shared by every log table.
     *
     * @param  array<string,mixed> $filters  Keys from self::FILTERS; empty values are ignored.
     */
    public static function filtered(array $filters): Builder
    {
        $modelClass = config('audit.model', AuditLog::class);
        $query = $modelClass::query()->latest()->latest((new $modelClass)->getKeyName());

        if ($search = $filters['search'] ?? null) {
            $query->where(function ($q) use ($search) {
                $q->where('user_name', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%")
                  ->orWhere('ip_address', 'like', "%{$search}%");
            });
        }

        if ($action   = $filters['action']   ?? null) $query->withAction($action);
        if ($module   = $filters['module']   ?? null) $query->forModule($module);
        if ($level    = $filters['level']    ?? null) $query->where('user_level', $level);
        if ($platform = $filters['platform'] ?? null) $query->where('platform', $platform);
        if ($dateFrom = $filters['dateFrom'] ?? null) $query->whereDate('created_at', '>=', $dateFrom);
        if ($dateTo   = $filters['dateTo']   ?? null) $query->whereDate('created_at', '<=', $dateTo);

        return $query;
    }
}
