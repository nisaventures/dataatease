<div class="table-wrap">
    <div class="table-scroll">
        <table class="table">
            <thead><tr><th>When</th><th>Who</th><th>What</th><th>Changes</th><th>Reason</th></tr></thead>
            <tbody>
            @forelse ($logs as $log)
                <tr>
                    <td class="nowrap">{{ $log->created_at->format('M j, Y g:i A') }}</td>
                    <td>{{ $log->actor_name ?? 'System' }}</td>
                    <td>{{ str_replace('_', ' ', ucfirst($log->event)) }}<span class="cell-sub">{{ str_replace('_', ' ', $log->auditable_type) }}</span></td>
                    <td><x-audit-diff :log="$log" /></td>
                    <td class="small">{{ $log->reason ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="empty"><x-icon name="activity" /><p>No changes recorded since the catalogue was set up.</p></div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
