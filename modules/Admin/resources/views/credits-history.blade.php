<div style="display:grid;gap:.75rem">
    <div>Balance: <strong>{{ $balance }}</strong> credits</div>
    <table style="width:100%;font-size:14px;border-collapse:collapse">
        <tr style="text-align:start;color:#71717a"><th style="text-align:start">When</th><th style="text-align:start">What</th><th style="text-align:start">Change</th><th style="text-align:start">Lot expires</th><th style="text-align:start">By</th></tr>
        @forelse ($entries as $e)
            <tr style="border-top:1px solid #f4f4f5">
                <td>{{ $e->created_at->format('j M Y, H:i') }}</td>
                <td>{{ $e->kind }}{{ $e->refund_reason ? ' · '.$e->refund_reason : '' }}{{ $e->trip_id ? ' · trip '.$e->trip_id : '' }}{{ $e->note && $e->kind !== 'expire' ? ' · '.$e->note : '' }}</td>
                <td style="font-weight:600;color:{{ $e->delta > 0 ? '#166534' : '#3f3f46' }}">{{ $e->delta > 0 ? '+'.$e->delta : '−'.abs($e->delta) }}</td>
                <td>{{ $e->remaining === null ? '' : ($e->expires_at ? $e->expires_at->format('j M Y') : 'Never') }}</td>
                <td>{{ $e->admin_id ? 'Team' : ($e->kind === 'spend' ? 'Organiser' : 'System') }}</td>
            </tr>
        @empty
            <tr><td colspan="5">No credits yet.</td></tr>
        @endforelse
    </table>
</div>
