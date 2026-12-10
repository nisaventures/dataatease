<x-layouts.ops title="Dashboard">
    <div class="page-header">
        <div>
            <h1>Good {{ now()->hour < 12 ? 'morning' : (now()->hour < 17 ? 'afternoon' : 'evening') }}, {{ strtok(auth('staff')->user()->name, ' ') }}</h1>
            <p>{{ now()->format('l') }}, {{ now()->appDate() }} · Atlanta time {{ now()->format('g:i A T') }}</p>
        </div>
        @can('cases.view')
            <div class="page-actions"><a href="{{ route('ops.cases.index') }}" class="btn btn-primary"><x-icon name="inbox" /> Work queues</a></div>
        @endcan
    </div>

    <div class="grid grid-4 mb-2">
        @foreach (['requested' => 'Waiting to start', 'ongoing' => 'In progress', 'invited' => 'Waiting on applicant', 'completed' => 'Completed (all time)'] as $status => $caption)
            <a class="card stat is-interactive" href="{{ route('ops.cases.index', ['queue' => $status]) }}">
                <x-status-badge :status="$status" />
                <div class="stat-value mt-1">{{ number_format($counts[$status] ?? 0) }}</div>
                <div class="stat-foot">{{ $caption }}</div>
            </a>
        @endforeach
    </div>
    <div class="grid grid-4 mb-2">
        <a class="card stat is-interactive" href="{{ route('ops.cases.index', ['queue' => 'overdue']) }}"><div class="stat-label"><span class="stat-icon tone-danger"><x-icon name="alert" /></span> Overdue</div><div class="stat-value">{{ $overdue->count() }}</div><div class="stat-foot">Past the target turnaround</div></a>
        <a class="card stat is-interactive" href="{{ route('ops.cases.index', ['queue' => 'due_soon']) }}"><div class="stat-label"><span class="stat-icon tone-warning"><x-icon name="clock" /></span> Due soon</div><div class="stat-value">{{ $dueSoon }}</div><div class="stat-foot">Within a day of the target</div></a>
        <div class="card stat"><div class="stat-label"><span class="stat-icon tone-info"><x-icon name="activity" /></span> Average age</div><div class="stat-value">{{ $avgDays ?: 0 }}</div><div class="stat-foot">Business days, open cases</div></div>
        <div class="card stat"><div class="stat-label"><span class="stat-icon tone-accent"><x-icon name="flag" /></span> Records found</div><div class="stat-value">{{ $recordsThisMonth }}</div><div class="stat-foot">In searches completed this month · {{ $completedThisMonth }} cases completed</div></div>
    </div>

    <div class="grid grid-3">
        <section class="card span-2">
            <div class="card-header"><h3>Oldest overdue cases</h3><a href="{{ route('ops.cases.index', ['queue' => 'overdue']) }}" class="btn btn-sm btn-ghost">All overdue</a></div>
            @if ($overdue->isEmpty())
                <div class="card-body"><div class="empty"><x-icon name="check-circle" /><p>Nothing is overdue.</p></div></div>
            @else
                <ul class="page-list">
                    @foreach ($overdue->take(8) as $order)
                        <li><span class="w-full"><a href="{{ route('ops.cases.show', $order) }}"><strong>{{ $order->applicant->fullName() }}</strong></a><span class="small muted"> · {{ $order->company->name }} · {{ $order->reference }}</span></span><x-status-badge :status="$order->status" /><x-days-badge :order="$order" /></li>
                    @endforeach
                </ul>
            @endif
        </section>
        <section class="card">
            <div class="card-header"><h3>Workload</h3><span class="small muted">Searches per person</span></div>
            <div class="card-body">
                @forelse ($workload as $row)
                    <div class="row-between small mb-2"><span>{{ $row['staff']->name }}</span><span class="num">Open <strong>{{ $row['open'] }}</strong> · Completed this week <strong>{{ $row['completed_week'] }}</strong></span></div>
                @empty
                    <p class="muted mb-0">No searches assigned yet.</p>
                @endforelse
            </div>
        </section>
        <section class="card span-2">
            <div class="card-header row-between"><h3>Recent activity</h3>@can('audit.view')<a href="{{ route('ops.activity.index') }}" class="small">Activity Explorer</a>@endcan</div>
            <div class="card-body">
                @forelse ($activity as $group)
                    <div class="activity-group">
                        <div class="activity-group-head">
                            @if ($group['order'])
                                <a href="{{ route('ops.cases.show', $group['order']) }}"><strong>{{ $group['order']->applicant?->fullName() }}</strong></a>
                                <span class="small muted">{{ $group['order']->reference }} · {{ $group['order']->company?->name }}</span>
                            @else
                                <strong>Sign-ins and settings</strong>
                            @endif
                            <span class="xsmall muted activity-group-time">{{ $group['last']->diffForHumans() }}</span>
                        </div>
                        <ul class="activity-sublist">
                            @foreach ($group['logs'] as $log)
                                <li>
                                    <span class="small"><strong>{{ \App\Support\ActivityLabels::event($log->event) }}</strong>@if ($log->auditable_type && $log->auditable_type !== 'order') · {{ \App\Support\ActivityLabels::record($log->auditable_type) }}@endif
                                    @if ($log->product_id && ($p = \App\Models\Product::withTrashed()->find($log->product_id)) && $log->auditable_type !== 'product') · {{ $p->name }}@endif</span>
                                    <span class="xsmall muted">{{ $log->actor_name ?? 'System' }} · {{ $log->created_at->format('g:i A') }}@if ($log->reason) · {{ \Illuminate\Support\Str::limit($log->reason, 60) }}@endif</span>
                                </li>
                            @endforeach
                            @if ($group['more'])<li class="xsmall muted activity-more">+ {{ $group['more'] }} more @if ($group['order'])· <a href="{{ route('ops.cases.show', [$group['order'], 'tab' => 'history']) }}">See the case history</a>@endif</li>@endif
                        </ul>
                    </div>
                @empty
                    <p class="muted mb-0">No activity yet.</p>
                @endforelse
            </div>
        </section>
    </div>
</x-layouts.ops>
