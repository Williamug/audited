{{-- Own markup, because Laravel's pagination views need Tailwind or Bootstrap. --}}
@if ($logs->hasPages())
    @php
        $current = $logs->currentPage();
        $last    = $logs->lastPage();
        $name    = $logs->getPageName();
        $pages   = array_unique(array_filter([1, $current - 1, $current, $current + 1, $last], fn ($page) => $page >= 1 && $page <= $last));
        $shown   = 0;
    @endphp
    <nav class="audited-ui-pages" aria-label="Pagination">
        <button type="button" wire:click="previousPage('{{ $name }}')" @disabled($logs->onFirstPage())>Previous</button>
        @foreach ($pages as $page)
            @if ($page > $shown + 1)<span class="audited-ui-muted" wire:key="gap-{{ $page }}">…</span>@endif
            <button type="button" wire:key="page-{{ $page }}" wire:click="gotoPage({{ $page }}, '{{ $name }}')" aria-label="Page {{ $page }}" @if ($page === $current) aria-current="page" @endif>{{ $page }}</button>
            @php $shown = $page; @endphp
        @endforeach
        <button type="button" wire:click="nextPage('{{ $name }}')" @disabled(! $logs->hasMorePages())>Next</button>
        <span class="audited-ui-muted">Showing {{ $logs->firstItem() }}–{{ $logs->lastItem() }} of {{ $logs->total() }} entries</span>
    </nav>
@endif
