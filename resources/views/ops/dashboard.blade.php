<x-layouts.ops title="Dashboard">
    <div class="page-header">
        <div>
            <h1>Good {{ now()->hour < 12 ? 'morning' : (now()->hour < 17 ? 'afternoon' : 'evening') }}, {{ strtok(auth('staff')->user()->name, ' ') }}</h1>
            <p>{{ now()->format('l') }}, {{ now()->appDate() }} · Atlanta time {{ now()->format('g:i A T') }}</p>
        </div>
        @can('cases.view')
            <div class="page-actions"><a href="{{ route('ops.cases.index') }}" class="btn btn-primary"><x-icon name="inbox" /> Work Queues</a></div>
        @endcan
    </div>

    <div class="grid grid-5 mb-2">
        @foreach (['invited' => 'Waiting on the Applicant', 'requested' => 'Waiting to Start', 'ongoing' => 'In Progress', 'completed' => 'Completed (All Time)'] as $status => $caption)
            <a class="card stat is-interactive" href="{{ route('ops.cases.index', ['queue' => $status]) }}">
                <x-status-badge :status="$status" />
                <div class="stat-value mt-1">{{ number_format($counts[$status] ?? 0) }}</div>
                <div class="stat-foot">{{ $caption }}</div>
            </a>
        @endforeach
        {{-- Records Found: choose the period; click the card to open those cases in the Work Queues. --}}
        <div class="card stat stat-records is-interactive" id="records-widget">
            <a class="stat-link" href="{{ route('ops.cases.index', $records->queueQuery()) }}" aria-label="Open the cases with records found, {{ strtolower($records->caption()) }}">
                <div class="stat-label"><span class="stat-icon tone-accent"><x-icon name="flag" /></span> Records Found</div>
            </a>
            <form method="GET" action="{{ route('ops.dashboard') }}#records-widget" class="stat-period" data-records-period data-no-loading>
                @foreach (request()->only(['clients', 'trend', 'client']) as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                <a class="stat-value" href="{{ route('ops.cases.index', $records->queueQuery()) }}" tabindex="-1">{{ number_format($recordsCount) }}</a>
                <label class="sr-only" for="records-period">Records Found Period</label>
                <select id="records-period" name="records" class="select select-sm stat-select" data-records-select>
                    @foreach (\App\Support\RecordsFoundPeriod::PERIODS as $key => $label)<option value="{{ $key }}" @selected($records->period === $key)>{{ $label }}</option>@endforeach
                </select>
                <div class="stat-custom" data-records-custom @if ($records->period !== 'custom') hidden @endif>
                    <x-field name="records_from" id="records-from" label="From" type="date" :value="$records->period === 'custom' ? $records->from->toDateString() : null" />
                    <x-field name="records_to" id="records-to" label="To" type="date" :value="$records->period === 'custom' ? $records->to->toDateString() : null" />
                    <button type="submit" class="btn btn-sm">Apply</button>
                </div>
            </form>
            <div class="stat-foot">{{ $records->caption() }}</div>
        </div>
    </div>

    @php
        $link = fn (array $q, string $anchor) => route('ops.dashboard', array_merge(request()->only(['clients', 'trend', 'client']), $q)).'#'.$anchor;
        $periodText = ['30d' => 'Last 30 days', 'week' => 'This week', 'month' => 'This month', 'ytd' => 'Year to date', 'year' => 'Last 12 months'];
        $maxReports = max(1, (int) $byClient['rows']->max('reports'));
        $maxSearches = max(1, (int) $byClient['rows']->max('searches'));
        $top = $byClient['rows']->take(10);
    @endphp
    <div class="grid grid-2 mb-2">
    <section class="card chart-card" id="clients-widget">
        <div class="card-header widget-head">
            <h3>Orders by Client</h3>
            <div class="segmented" role="group" aria-label="Period for orders by client">
                @foreach (\App\Http\Controllers\Ops\DashboardController::PERIODS as $key => $label)
                    <a href="{{ $link(['clients' => $key], 'clients-widget') }}" aria-pressed="{{ $periods['clients'] === $key ? 'true' : 'false' }}">{{ $label }}</a>
                @endforeach
            </div>
        </div>
        <div class="card-body">
            <p class="small muted mt-0">{{ $periodText[$periods['clients']] }} (since {{ $byClient['from']->appDate() }}) · {{ number_format($byClient['rows']->sum('reports')) }} {{ str('report')->plural($byClient['rows']->sum('reports')) }} · {{ number_format($byClient['rows']->sum('searches')) }} {{ str('search')->plural($byClient['rows']->sum('searches')) }}</p>
            @if ($top->isEmpty())
                <div class="empty"><x-icon name="building" /><p>No orders in this period.</p></div>
            @else
                <table class="client-bars">
                    <thead><tr><th scope="col">Client</th><th scope="col">Reports</th><th scope="col">Searches</th></tr></thead>
                    <tbody>
                        @foreach ($top as $row)
                            <tr>
                                <th scope="row"><a href="{{ route('ops.clients.show', $row['company']) }}">{{ $row['company']->name }}</a></th>
                                <td><span class="hbar-track" aria-hidden="true"><span class="w-{{ (int) (round($row['reports'] / $maxReports * 20) * 5) }}"></span></span><span class="num">{{ number_format($row['reports']) }}</span></td>
                                <td><span class="hbar-track is-alt" aria-hidden="true"><span class="w-{{ (int) (round($row['searches'] / $maxSearches * 20) * 5) }}"></span></span><span class="num">{{ number_format($row['searches']) }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($byClient['rows']->count() > 10)<p class="xsmall muted mb-0 mt-1">The 10 clients with the most reports are shown; {{ $byClient['rows']->count() - 10 }} more ordered in this period.</p>@endif
            @endif
        </div>
    </section>

    <section class="card chart-card" id="trend-widget">
        <div class="card-header widget-head">
            <h3>Reports Ordered Over Time</h3>
            <div class="widget-tools">
                <form method="GET" action="{{ route('ops.dashboard') }}#trend-widget">
                    @foreach (request()->only(['clients', 'trend']) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                    <label class="sr-only" for="trend-client">Client</label>
                    <select id="trend-client" name="client" class="select select-sm" data-auto-submit>
                        <option value="">All Clients</option>
                        @foreach ($clients as $c)<option value="{{ $c->id }}" @selected($trendClient?->id === $c->id)>{{ $c->name }}</option>@endforeach
                    </select>
                    <noscript><button class="btn btn-sm">Show</button></noscript>
                </form>
                <div class="segmented" role="group" aria-label="Period for reports over time">
                    @foreach (\App\Http\Controllers\Ops\DashboardController::PERIODS as $key => $label)
                        <a href="{{ $link(['trend' => $key], 'trend-widget') }}" aria-pressed="{{ $periods['trend'] === $key ? 'true' : 'false' }}">{{ $label }}</a>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="card-body">
            <p class="small muted mt-0">{{ $trendClient?->name ?? 'All clients' }} · {{ ['30d' => 'Last 30 days, by day', 'week' => 'Last 8 weeks', 'month' => 'Last 12 months', 'ytd' => 'This year, by month', 'year' => 'Last 5 years'][$periods['trend']] }} · {{ number_format($trend->sum('placed')) }} {{ str('report')->plural($trend->sum('placed')) }}</p>
            <x-chart :rows="$trend" :bars="['placed' => 'Reports Ordered']" summary="Reports ordered per period." />
        </div>
    </section>
    </div>

    <div class="grid grid-3">
        <section class="card span-2">
            <div class="card-header"><h3>Oldest Overdue Cases</h3><a href="{{ route('ops.cases.index', ['queue' => 'overdue']) }}" class="btn btn-sm btn-ghost">All Overdue</a></div>
            @if ($overdue->isEmpty())
                <div class="card-body"><div class="empty"><x-icon name="check-circle" /><p>Nothing is overdue.</p></div></div>
            @else
                <ul class="page-list">
                    @foreach ($overdue->take(8) as $order)
                        <li><span class="w-full"><a href="{{ route('ops.cases.show', $order) }}"><strong>{{ $order->applicant->fullName() }}</strong></a><span class="small muted"> · {{ $order->company->name }} · <span class="nowrap-id">{{ $order->reference }}</span></span></span><x-status-badge :status="$order->status" /><x-days-badge :order="$order" /></li>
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
            <div class="card-header row-between"><h3>Recent Activity</h3>@can('audit.view')<a href="{{ route('ops.activity.index') }}" class="small">Activity Explorer</a>@endcan</div>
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
