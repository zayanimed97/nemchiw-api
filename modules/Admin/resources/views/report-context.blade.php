<div style="display:grid;gap:.75rem">
    <div><strong>Target:</strong> {{ $report->target_type }} · {{ $report->target_id }}</div>
    <div><strong>Person behind it:</strong> {{ $context['person'] ?? 'none (a place)' }}</div>
    <div><strong>Reason:</strong> {{ $report->reason }} @if ($report->note) · “{{ $report->note }}” @endif</div>
    <div><strong>Earlier reports on the same target:</strong> {{ $context['earlier'] }}</div>
    @if ($context['messages'])
        <div><strong>Chat between the reporter and this person</strong></div>
        <div style="max-height:320px;overflow:auto;display:grid;gap:.25rem;font-size:.9em">
            @foreach ($context['messages'] as $m)
                <div>{{ $m['at'] }} · {{ $m['sender'] === $report->reporter_id ? 'Reporter' : 'Reported' }}: {{ $m['body'] }}</div>
            @endforeach
        </div>
    @endif
</div>
