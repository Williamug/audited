<?php

namespace Williamug\Audited\Livewire;

use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;
use Williamug\Audited\Models\AuditLog;
use Williamug\Audited\Support\AuditAccess;
use Williamug\Audited\Support\AuditLogQuery;

class AuditLogTable extends Component
{
    use WithPagination;

    public string $search = '';
    public string $action = '';
    public string $module = '';
    public string $level = '';
    public string $platform = '';
    public string $dateFrom = '';
    public string $dateTo = '';
    public int $perPage = 15;
    public mixed $expandedId = null;

    // Runs on the first render and on every later Livewire request.
    public function boot(): void
    {
        AuditAccess::authorize();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'action', 'module', 'level', 'platform', 'dateFrom', 'dateTo', 'perPage'])) {
            $this->resetPage();
        }
    }

    public function toggleExpand(mixed $id): void
    {
        $this->expandedId = $this->expandedId == $id ? null : $id;
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'action', 'module', 'level', 'platform', 'dateFrom', 'dateTo']);
        $this->resetPage();
    }

    public function hasActiveFilters(): bool
    {
        return (bool) ($this->search || $this->action || $this->module
            || $this->level || $this->platform || $this->dateFrom || $this->dateTo);
    }

    public function render(): View
    {
        /** @var class-string<AuditLog> $modelClass */
        $modelClass = config('audit.model', AuditLog::class);

        $query = AuditLogQuery::filtered($this->only(AuditLogQuery::FILTERS));

        return view('audited::livewire.audit-log-table', [
            'logs'             => $query->paginate($this->perPage > 0 ? $this->perPage : 15),
            'allActions'       => $modelClass::distinct()->orderBy('action')->pluck('action')->filter()->values(),
            'allModules'       => $modelClass::distinct()->orderBy('module')->pluck('module')->filter()->values(),
            'allLevels'        => $modelClass::distinct()->orderBy('user_level')->pluck('user_level')->filter()->values(),
            'hasActiveFilters' => $this->hasActiveFilters(),
        ]);
    }
}
