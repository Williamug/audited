@if ($logs->isEmpty())
    <p class="audited-timeline-empty">No audit history found.</p>
@else
    <ul role="list" class="audited-timeline-list">
        @foreach ($logs as $log)
            <li class="audited-timeline-entry" data-audited-action="{{ $log->action }}">
                @unless ($loop->last)<span class="audited-timeline-connector" aria-hidden="true"></span>@endunless
                <span class="audited-timeline-dot" aria-hidden="true"></span>

                <div class="audited-timeline-head">
                    <span class="audited-action-badge">{{ $log->action_label }}</span>
                    <span class="audited-module-label">{{ $log->module }}</span>
                    <time class="audited-timestamp" datetime="{{ $log->created_at->toIso8601String() }}" title="{{ $log->created_at->format('M j, Y g:i A') }}">{{ $log->created_at->diffForHumans() }}</time>
                </div>

                <p class="audited-timeline-description">{{ $log->description }}</p>

                @if ($log->user_name)
                    <p class="audited-timeline-actor">
                        {{ $log->user_name }}
                        @if ($log->causer_type && $log->causer_type !== 'user')
                            <span class="audited-causer-badge">{{ $log->causer_type }}</span>
                        @endif
                    </p>
                @endif

                @if ($showValues)
                    @include('audited::partials.changes')
                @endif
            </li>
        @endforeach
    </ul>
@endif
