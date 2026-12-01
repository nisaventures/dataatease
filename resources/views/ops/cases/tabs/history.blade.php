<div class="grid grid-3">
    <section class="card">
        <div class="card-header"><h3>Status</h3></div>
        <div class="card-body">
            <ul class="timeline small">
                @foreach ($order->statusHistory as $h)
                    <li><strong>{{ ucfirst($h->to) }}</strong>@if ($h->reason) · {{ $h->reason }}@endif<div class="muted xsmall">{{ $h->created_at->appDateTime() }} · {{ $h->actor?->name ?? ($h->actor_type ? ucfirst(str_replace('_', ' ', $h->actor_type)) : 'System') }}</div></li>
                @endforeach
            </ul>
        </div>
    </section>
    <div class="table-wrap span-2">
        <div class="table-toolbar"><strong>Change history</strong><span class="small muted">Last 100 changes to the case, applicant and searches</span></div>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>When</th><th>Who</th><th>What</th><th>Changes</th><th>Reason</th></tr></thead>
                <tbody>
                @foreach ($history as $log)
                    <tr>
                        <td class="nowrap">{{ $log->created_at->appDateTime() }}</td>
                        <td>{{ $log->actor_name ?? 'System' }}<span class="cell-sub">{{ ucfirst($log->actor_type ?? '') }}</span></td>
                        <td>{{ str_replace('_', ' ', ucfirst($log->event)) }}<span class="cell-sub">{{ str_replace('_', ' ', $log->auditable_type) }}</span></td>
                        <td><x-audit-diff :log="$log" /></td>
                        <td class="small">{{ $log->reason ?? '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
