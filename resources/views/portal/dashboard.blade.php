<x-layouts.portal title="Dashboard">
    <div class="page-header">
        <div>
            <h1>Welcome, {{ strtok($user->name, ' ') }}</h1>
            <p>{{ $company->name }} · Employment Screening Dashboard</p>
        </div>
        <div class="page-actions">
            @if (empty($portalPreview))<a href="{{ route('portal.orders.create') }}" class="btn btn-primary"><x-icon name="plus" /> New Order</a>@endif
        </div>
    </div>
    <div class="dashboard-titles">

    <div class="grid grid-4 mb-2">
        @foreach (['invited' => 'Waiting for the Applicant', 'requested' => 'Submitted to Data At Ease', 'ongoing' => 'Searches in Progress', 'completed' => 'Reports Ready'] as $status => $caption)
            <a class="card stat is-interactive" href="{{ empty($portalPreview) ? route('portal.orders.index', ['status' => $status]) : '#main' }}">
                <x-status-badge :status="$status" />
                <div class="stat-value mt-1">{{ $counts[$status] ?? 0 }}</div>
                <div class="stat-foot">{{ $caption }}</div>
            </a>
        @endforeach
    </div>

    @php
        $filterLink = fn (string $widget, string $period) => empty($portalPreview) ? route('portal.dashboard', array_merge(request()->only(['orders', 'searches']), [$widget => $period])).'#'.$widget.'-widget' : '#main';
        $maxSearch = max(1, (int) ($searchesByType['rows']->max('count') ?? 1));
    @endphp
    <div class="grid grid-2 mb-2">
        <section class="card chart-card" id="orders-widget">
            <div class="card-header widget-head">
                <h3>Orders Placed</h3>
                <div class="segmented" role="group" aria-label="Orders period">
                    @foreach (\App\Http\Controllers\Portal\DashboardController::PERIODS as $key => $label)
                        <a href="{{ $filterLink('orders', $key) }}" aria-pressed="{{ $periods['orders'] === $key ? 'true' : 'false' }}">{{ $label }}</a>
                    @endforeach
                </div>
            </div>
            <div class="card-body">
                <p class="small muted mt-0">{{ ['week' => 'Last 8 weeks', 'month' => 'Last 12 months', 'ytd' => 'This year, by month', 'year' => 'Last 5 years'][$periods['orders']] }} · {{ number_format($ordersOverTime->sum('placed')) }} {{ str('order')->plural($ordersOverTime->sum('placed')) }}</p>
                <x-chart :rows="$ordersOverTime" :bars="['placed' => 'Orders Placed']" summary="Orders placed per period." />
            </div>
        </section>
        <section class="card chart-card" id="searches-widget">
            <div class="card-header widget-head">
                <h3>Searches Ordered</h3>
                <div class="segmented" role="group" aria-label="Searches period">
                    @foreach (\App\Http\Controllers\Portal\DashboardController::PERIODS as $key => $label)
                        <a href="{{ $filterLink('searches', $key) }}" aria-pressed="{{ $periods['searches'] === $key ? 'true' : 'false' }}">{{ $label }}</a>
                    @endforeach
                </div>
            </div>
            <div class="card-body">
                <p class="small muted mt-0">{{ ['week' => 'This week', 'month' => 'This month', 'ytd' => 'Year to date', 'year' => 'Last 12 months'][$periods['searches']] }} (since {{ $searchesByType['from']->appDate() }}) · {{ number_format($searchesByType['total']) }} {{ str('search')->plural($searchesByType['total']) }}</p>
                @forelse ($searchesByType['rows'] as $row)
                    <div class="hbar">
                        <span class="hbar-name">{{ $row['name'] }}</span>
                        <span class="hbar-track" aria-hidden="true"><span class="w-{{ (int) (round($row['count'] / $maxSearch * 20) * 5) }}"></span></span>
                        <span class="hbar-count num">{{ $row['count'] }}</span>
                    </div>
                @empty
                    <div class="empty"><x-icon name="search" /><p>No searches ordered in this period.</p></div>
                @endforelse
            </div>
        </section>
    </div>

    <div class="grid grid-3">
        <section class="card span-2">
            <div class="card-header"><h3>Recent Orders</h3></div>
            <div class="card-body">
                @if ($recent->isEmpty())
                    <div class="empty">
                        <x-icon name="folder" />
                        <h3>No Orders Yet</h3>
                        <p>Place an order to invite your first applicant.</p>
                    </div>
                @else
                    <ul class="page-list">
                        @foreach ($recent as $order)
                            <li>
                                <span class="w-full"><a href="{{ empty($portalPreview) ? route('portal.orders.show', $order) : '#main' }}"><strong>{{ $order->applicant->fullName() }}</strong></a><span class="cell-sub small muted"> · {{ $order->reference }} · {{ $order->created_at->appDate() }}</span></span>
                                <x-status-badge :status="$order->status" />
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>
        <section class="card">
            <div class="card-header"><h3>Needs Your Attention</h3></div>
            <div class="card-body">
                @forelse ($attention as $item)
                    <a class="attention-item tone-border-{{ $item['tone'] }}" href="{{ empty($portalPreview) ? route('portal.orders.show', $item['order']) : '#main' }}">
                        <strong>{{ $item['order']->applicant->fullName() }}</strong>
                        <span class="small">{{ $item['reason'] }}</span>
                    </a>
                @empty
                    <div class="empty"><x-icon name="check-circle" /><p>Nothing needs your attention.</p></div>
                @endforelse
            </div>
        </section>
        <section class="card span-2">
            <div class="card-header"><h3>Recent Activity</h3></div>
            <div class="card-body">
                @forelse ($activity as $group)
                    <div class="activity-group">
                        <div class="activity-group-head">
                            <a href="{{ empty($portalPreview) ? route('portal.orders.show', $group['order']) : '#main' }}"><strong>{{ $group['order']->applicant?->fullName() }}</strong></a>
                            <span class="small muted">{{ $group['order']->reference }}</span>
                            <x-status-badge :status="$group['order']->status" />
                            <span class="xsmall muted activity-group-time">{{ $group['last']->diffForHumans() }}</span>
                        </div>
                        <ul class="activity-sublist">
                            @foreach ($group['lines'] as $line)
                                <li><span class="small"><strong>{{ $line['title'] }}</strong>@if ($line['detail']) · {{ $line['detail'] }}@endif</span><span class="xsmall muted">{{ $line['at']->appDateTime() }}</span></li>
                            @endforeach
                            @if ($group['more'] && empty($portalPreview))<li class="xsmall activity-more"><a href="{{ route('portal.orders.show', $group['order']) }}#history">+ {{ $group['more'] }} earlier · Full history</a></li>@endif
                        </ul>
                    </div>
                @empty
                    <p class="muted mb-0">No activity yet.</p>
                @endforelse
            </div>
        </section>
        <section class="card">
            <div class="card-header"><h3>Your Company</h3></div>
            <div class="card-body small">
                <p class="mb-0"><strong>{{ $company->name }}</strong></p>
                <p class="muted">{{ collect([$company->city, $company->state, $company->country_code])->filter()->implode(', ') }}</p>
                <p class="mb-0">Team members: <strong>{{ $teamSize }}</strong> of {{ $company->max_users }}</p>
                <p class="mb-0">Two-step login: <strong>{{ $company->require_two_factor ? 'Required' : 'Optional' }}</strong></p>
            </div>
        </section>
    </div>
    </div>
</x-layouts.portal>
