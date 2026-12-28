<div class="table-wrap">
    <div class="table-toolbar"><strong>Change history</strong><span class="small muted">Every change to this client, its users, packages, and prices</span></div>
    <div class="table-scroll">
        <table class="table">
            <thead><tr><th>When</th><th>Who</th><th>What</th><th>Changes</th><th>Reason</th></tr></thead>
            <tbody>
            @forelse ($logs as $log)
                <tr>
                    <td class="nowrap">{{ $log->created_at->appDate() }}<span class="cell-sub">{{ $log->created_at->format('g:i A') }}</span></td>
                    @php [$actorType, $actorName] = $log->realActor(); @endphp
                    <td>{{ $actorName ?? ($actorType === 'client' ? 'Client user' : 'System') }}<span class="cell-sub">{{ ucfirst($actorType ?? '') }}</span></td>
                    <td>{{ str_replace('_', ' ', ucfirst($log->event)) }}<span class="cell-sub">{{ str_replace('_', ' ', $log->auditable_type ?? '') }}</span></td>
                    <td><x-audit-diff :log="$log" /></td>
                    <td class="small">{{ $log->reason ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="empty"><x-icon name="activity" /><p>No changes recorded yet.</p></div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $logs->links() }}
</div>
