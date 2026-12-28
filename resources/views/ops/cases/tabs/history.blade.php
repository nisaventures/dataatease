<div class="grid grid-3">
    <section class="card">
        <div class="card-header"><h3>Status</h3></div>
        <div class="card-body">
            <ul class="timeline small">
                @php $times = \App\Support\Text::occurrences($order->statusHistory, fn ($h) => $h->to); @endphp
                @foreach ($order->statusHistory as $h)
                    <li><strong>{{ $h->to === 'cancelled' ? 'Canceled' : ucfirst($h->to) }}{{ \App\Support\Text::times($times[$h->id]) }}</strong>@if ($h->reason) · {{ $h->reason }}@endif<div class="muted xsmall">{{ $h->created_at->appDateTime() }} · {{ $h->actor?->name ?? ($h->actor_type ? ucfirst(str_replace('_', ' ', $h->actor_type)) : 'System') }}</div></li>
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
                        @php $times = \App\Support\Text::occurrences($group['logs'], fn ($l) => $l->event.'|'.$l->auditable_type.'|'.$l->auditable_id); @endphp
                        @foreach ($group['logs'] as $log)
                            <tr>
                                <td class="nowrap">{{ $log->created_at->appDateTime() }}</td>
                                @php [$actorType, $actorName] = $log->realActor(); @endphp
                                <td>{{ $actorName ?? ($actorType === 'client' ? 'Client user' : 'System') }}<span class="cell-sub">{{ $actorType === 'client' ? 'Client user' : ucfirst($actorType ?? 'system') }}</span></td>
                                <td>{{ \App\Support\ActivityLabels::event($log->event) }}{{ \App\Support\Text::times($times[$log->id]) }}<span class="cell-sub">{{ \App\Support\ActivityLabels::record($log->auditable_type) }}</span></td>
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
