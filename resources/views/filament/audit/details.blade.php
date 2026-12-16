{{-- One audit entry (App\Filament\Resources\AuditLogResource, the Details action): who, when, from
     where, and what changed. Styles: public/css/majestic-admin.css, "Audit log" (.mg-audit…). --}}
@php
    $changes = $entry->changeSet();
    $show = fn (mixed $value): string => match (true) {
        $value === null => '—',
        is_bool($value) => $value ? 'yes' : 'no',
        is_array($value) => json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        default => (string) $value,
    };
    // An edit: {field: {before, after}}. A creation or deletion: {after: {…}} / {before: {…}}.
    $isDiff = $changes !== [] && collect($changes)->every(fn ($v) => is_array($v) && array_key_exists('before', $v) && array_key_exists('after', $v));
    $snapshot = ! $isDiff && count($changes) === 1 && in_array(array_key_first($changes), ['before', 'after'], true) ? $changes[array_key_first($changes)] : null;
@endphp

<div class="mg-audit">
    <dl class="mg-audit-meta">
        <div><dt>When</dt><dd>{{ $entry->created_at?->utc()->format('j M Y, H:i:s') }} UTC</dd></div>
        <div><dt>Who</dt><dd>{{ $entry->actor_name ?? 'System' }}</dd></div>
        <div><dt>From</dt><dd class="mg-mono">{{ $entry->ip ?? '—' }}</dd></div>
        <div><dt>Entry</dt><dd class="mg-mono">#{{ $entry->id }} · {{ substr((string) $entry->hash, 0, 12) }}…</dd></div>
    </dl>
    @if ($entry->user_agent)
        <p class="mg-audit-agent">{{ $entry->user_agent }}</p>
    @endif

    @if ($isDiff)
        <table class="mg-report-table mg-audit-table">
            <thead><tr><th>Field</th><th>Before</th><th>After</th></tr></thead>
            <tbody>
                @foreach ($changes as $field => $change)
                    <tr>
                        <td class="mg-mono">{{ $field }}</td>
                        <td><pre>{{ $show($change['before']) }}</pre></td>
                        <td><pre>{{ $show($change['after']) }}</pre></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @elseif (is_array($snapshot))
        <table class="mg-report-table mg-audit-table">
            <thead><tr><th>Field</th><th>{{ array_key_first($changes) === 'after' ? 'Value' : 'Value when deleted' }}</th></tr></thead>
            <tbody>
                @foreach ($snapshot as $field => $value)
                    <tr><td class="mg-mono">{{ $field }}</td><td><pre>{{ $show($value) }}</pre></td></tr>
                @endforeach
            </tbody>
        </table>
    @elseif ($changes !== [])
        <table class="mg-report-table mg-audit-table">
            <tbody>
                @foreach ($changes as $field => $value)
                    <tr><td class="mg-mono">{{ $field }}</td><td><pre>{{ $show($value) }}</pre></td></tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="mg-muted">Nothing else was recorded for this entry.</p>
    @endif
</div>
