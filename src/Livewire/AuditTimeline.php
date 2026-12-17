<?php

namespace Williamug\Audited\Livewire;

use Illuminate\Database\Eloquent\Model;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Williamug\Audited\Models\AuditLog;

class AuditTimeline extends Component
{
    use WithPagination;

    // Locked: these are chosen by the page author. Without this the browser could
    // point the component at another record or reveal hidden values.
    #[Locked]
    public string $subjectType;

    #[Locked]
    public int|string $subjectId;

    #[Locked]
    public int $perPage = 10;

    #[Locked]
    public bool $showValues = false;

    public function mount(Model $subject, int $perPage = 10, bool $showValues = false): void
    {
        $this->subjectType  = get_class($subject);
        $this->subjectId    = $subject->getKey();
        $this->perPage      = $perPage;
        $this->showValues   = $showValues;
    }

    public function render(): View
    {
        /** @var class-string<AuditLog> $modelClass */
        $modelClass = config('audit.model', AuditLog::class);

        // Query by the stored reference rather than loading the subject, so the
        // history stays readable after the record itself is deleted.
        $logs = $modelClass::query()
            ->where('subject_type', $this->subjectType)
            ->where('subject_id', $this->subjectId)
            ->latest()
            ->latest((new $modelClass)->getKeyName()) // entries saved in the same second
            ->paginate($this->perPage);

        return view('audited::livewire.audit-timeline', [
            'logs'       => $logs,
            'showValues' => $this->showValues,
        ]);
    }
}
