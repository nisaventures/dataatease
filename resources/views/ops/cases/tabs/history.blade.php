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
    <div class="span-2 stack">
        @forelse ($history as $group)
            <div class="table-wrap history-group">
                <div class="table-toolbar">
                    <strong><x-icon :name="$group['icon']" class="icon" /> {{ $group['title'] }}</strong>
                    <span class="small muted">{{ $group['logs']->count() }} {{ str('change')->plural($group['logs']->count()) }} · Last {{ $group['logs']->first()->created_at->appDateTime() }}</span>
                </div>
                <div class="table-scroll">
                    <table class="table">
                        <thead><tr><th>When</th><th>Who</th><th>What</th><th>Changes</th><th>Reason</th></tr></thead>
                        <tbody>
                        @foreach ($group['logs'] as $log)
                            <tr>
                                <td class="nowrap">{{ $log->created_at->appDateTime() }}</td>
                                <td>{{ $log->actor_name ?? 'System' }}<span class="cell-sub">{{ $log->actor_type === 'client' ? 'Client user' : ucfirst($log->actor_type ?? 'system') }}</span></td>
                                <td>{{ \App\Support\ActivityLabels::event($log->event) }}<span class="cell-sub">{{ \App\Support\ActivityLabels::record($log->auditable_type) }}</span></td>
                                <td><x-audit-diff :log="$log" /></td>
                                <td class="small">{{ $log->reason ?? '—' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @empty
            <div class="card"><div class="card-body empty"><x-icon name="activity" /><p>No changes recorded yet.</p></div></div>
        @endforelse
    </div>
</div>
