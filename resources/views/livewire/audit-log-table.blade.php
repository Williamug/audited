<div class="audited-log-table audited-ui">
    @include('audited::partials.styles')
    <div class="audited-ui-theme">

        <div class="audited-log-table-filters">
            {{-- No type attribute: Tailwind's forms plugin would restyle type="text". --}}
            <input wire:model.live.debounce.300ms="search" class="audited-log-table-search"
                placeholder="Search user, description, IP address..." aria-label="Search user, description or IP address">

            <select wire:model.live="action" class="audited-log-table-select" aria-label="Action">
                <option value="">All Actions</option>
                @foreach ($allActions as $a)
                    <option value="{{ $a }}">{{ (new \Williamug\Audited\Models\AuditLog(['action' => $a]))->action_label }}</option>
                @endforeach
            </select>

            <select wire:model.live="module" class="audited-log-table-select" aria-label="Module">
                <option value="">All Modules</option>
                @foreach ($allModules as $m)
                    <option value="{{ $m }}">{{ $m }}</option>
                @endforeach
            </select>

            @if (count($allLevels))
                <select wire:model.live="level" class="audited-log-table-select" aria-label="Level" wire:key="audited-level">
                    <option value="">All Levels</option>
                    @foreach ($allLevels as $l)
                        <option value="{{ $l }}">{{ $l }}</option>
                    @endforeach
                </select>
            @endif

            <select wire:model.live="platform" class="audited-log-table-select" aria-label="Platform" wire:key="audited-platform">
                <option value="">All Platforms</option>
                <option value="web">Web</option>
                <option value="mobile">Mobile</option>
                <option value="cli">CLI</option>
            </select>

            <label><span class="audited-ui-muted">From</span> <input wire:model.live="dateFrom" type="date" class="audited-log-table-date"></label>
            <label><span class="audited-ui-muted">To</span> <input wire:model.live="dateTo" type="date" class="audited-log-table-date"></label>

            @if ($hasActiveFilters)
                <button type="button" wire:click="clearFilters" class="audited-log-table-clear">Clear Filters</button>
            @endif
        </div>

        <div class="audited-ui-scroll">
            <table>
                <thead>
                    <tr>
                        @foreach (['Date & Time', 'User', 'Action', 'Module', 'Description', 'Platform', 'Details'] as $heading)
                            <th scope="col">{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        @php $expanded = $expandedId == $log->id; @endphp
                        <tr wire:key="audited-row-{{ $log->id }}" class="audited-log-table-row {{ $expanded ? 'audited-log-table-row--expanded' : '' }}">
                            <td class="audited-ui-nowrap audited-ui-muted">{{ $log->created_at->format('d M Y, H:i') }}</td>
                            <td>
                                {{ $log->user_name ?? '—' }}
                                @if ($log->causer_type && $log->causer_type !== 'user')
                                    <span class="audited-causer-badge">{{ $log->causer_type }}</span>
                                @endif
                                @if ($log->user_level)<p class="audited-ui-muted">{{ $log->user_level }}</p>@endif
                            </td>
                            <td data-audited-action="{{ $log->action }}"><span class="audited-action-badge">{{ $log->action_label }}</span></td>
                            <td>{{ $log->module }}</td>
                            <td class="audited-ui-wide">{{ $log->description }}</td>
                            <td><span class="audited-platform-badge audited-platform-badge--{{ $log->platform }} audited-ui-muted">{{ ['web' => 'Web', 'mobile' => 'Mobile', 'cli' => 'CLI'][$log->platform] ?? '—' }}</span></td>
                            <td>
                                <button type="button" wire:click="toggleExpand({{ \Illuminate\Support\Js::from($log->id) }})" class="audited-log-table-toggle"
                                    aria-expanded="{{ $expanded ? 'true' : 'false' }}" aria-label="{{ $expanded ? 'Close' : 'View' }} details: {{ $log->description }}">{{ $expanded ? 'Close' : 'View' }}</button>
                            </td>
                        </tr>

                        @if ($expanded)
                            <tr wire:key="audited-detail-{{ $log->id }}" class="audited-log-table-detail">
                                <td colspan="7">
                                    @if ($log->old_values || $log->new_values)
                                        <h4>Changes</h4>
                                        @include('audited::partials.changes')
                                    @endif

                                    <div class="audited-log-table-detail-context">
                                        <h4>Request Context</h4>
                                        <dl>
                                            @foreach ([
                                                'IP address' => $log->ip_address,
                                                'Request'    => $log->url ? trim($log->http_method . ' ' . $log->url) : null,
                                                'Route'      => $log->route_name,
                                                'Guard'      => $log->auth_guard,
                                                'Actor type' => $log->causer_type,
                                                'User agent' => $log->user_agent,
                                                'Request ID' => $log->request_id,
                                            ] as $label => $value)
                                                @if ($value)<dt>{{ $label }}</dt><dd>{{ $value }}</dd>@endif
                                            @endforeach
                                        </dl>
                                    </div>

                                    @if ($log->tags)
                                        <div class="audited-log-table-detail-tags">
                                            <h4>Tags</h4>
                                            <dl>
                                                @foreach ($log->tags as $key => $value)
                                                    <dt>{{ $key }}</dt><dd>{{ \Williamug\Audited\Support\ValueFormatter::format($value) }}</dd>
                                                @endforeach
                                            </dl>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr><td colspan="7" class="audited-ui-muted">No audit logs found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('audited::partials.pagination')
    </div>
</div>
