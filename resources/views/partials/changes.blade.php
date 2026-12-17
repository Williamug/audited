@php
    // updated_at stays in the log, but it changes on every save and says nothing here.
    $fields = array_diff(array_keys(($old = $log->old_values ?? []) + ($new = $log->new_values ?? [])), ['updated_at']);
@endphp
@if ($fields)
    <div class="audited-values-diff">
        <table>
            <thead><tr><th scope="col">Field</th><th scope="col">Before</th><th scope="col">After</th></tr></thead>
            <tbody>
                @foreach ($fields as $field)
                    <tr>
                        <td class="audited-values-diff-field">{{ $field }}</td>
                        <td class="audited-values-diff-before">{{ \Williamug\Audited\Support\ValueFormatter::format($old[$field] ?? null) }}</td>
                        <td class="audited-values-diff-after">{{ \Williamug\Audited\Support\ValueFormatter::format($new[$field] ?? null) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
