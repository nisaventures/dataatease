<x-layouts.portal title="Dashboard">
    <div class="page-header">
        <div>
            <h1>Welcome, {{ strtok($user->name, ' ') }}</h1>
            <p>{{ $company->name }} · background screening overview</p>
        </div>
        <div class="page-actions">
            @if (empty($portalPreview))<a href="{{ route('portal.orders.create') }}" class="btn btn-primary"><x-icon name="plus" /> New order</a>@endif
        </div>
    </div>

    <div class="grid grid-4 mb-2">
        @foreach (['invited' => 'Waiting for the applicant', 'requested' => 'Submitted to Data@Ease', 'ongoing' => 'Searches in progress', 'completed' => 'Reports ready'] as $status => $caption)
            <a class="card stat is-interactive" href="{{ empty($portalPreview) ? route('portal.orders.index', ['status' => $status]) : '#main' }}">
                <x-status-badge :status="$status" />
                <div class="stat-value mt-1">{{ $counts[$status] ?? 0 }}</div>
                <div class="stat-foot">{{ $caption }}</div>
            </a>
        @endforeach
    </div>

    @php $showSpend = ! empty($portalPreview) || $user->can('invoices.view'); @endphp
    <div class="grid {{ $showSpend ? 'grid-2' : '' }} mb-2">
        <section class="card chart-card">
            <div class="card-header"><h3>Orders by month</h3></div>
            <div class="card-body">
                <x-chart :rows="$pipeline" :bars="['placed' => 'Ordered', 'completed' => 'Reports ready']" summary="Orders placed and reports completed in each of the last six months." />
            </div>
        </section>
        @if ($showSpend)
            <section class="card chart-card">
                <div class="card-header row-between"><h3>Spend</h3>@if (empty($portalPreview))<a href="{{ route('portal.invoices.index') }}" class="small">Invoices</a>@endif</div>
                <div class="card-body">
                    <div class="row-between mb-1">
                        <div><div class="stat-label">Invoiced this year</div><div class="stat-value num">{{ \App\Support\Money::format(\App\Support\Money::decimal($spend['year'])) }}</div></div>
                        <div class="text-right"><div class="stat-label">Open balance</div><div class="stat-value num {{ $spend['overdue'] ? 'text-danger' : '' }}">{{ \App\Support\Money::format(\App\Support\Money::decimal($spend['outstanding'])) }}</div>@if ($spend['overdue'])<div class="xsmall text-danger">{{ $spend['overdue'] }} overdue</div>@endif</div>
                    </div>
                    <x-chart :rows="$spend['months']" :bars="['invoiced' => 'Invoiced']" :money="true" summary="Amount invoiced in each of the last six months." />
                </div>
            </section>
        @endif
    </div>

    <div class="grid grid-3">
        <section class="card span-2">
            <div class="card-header"><h3>Recent orders</h3></div>
            <div class="card-body">
                @if ($recent->isEmpty())
                    <div class="empty">
                        <x-icon name="folder" />
                        <h3>No orders yet</h3>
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
            <div class="card-header"><h3>Needs your attention</h3></div>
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
            <div class="card-header"><h3>Recent activity</h3></div>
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
                            @if ($group['more'] && empty($portalPreview))<li class="xsmall activity-more"><a href="{{ route('portal.orders.show', $group['order']) }}#history">+ {{ $group['more'] }} earlier · full history</a></li>@endif
                        </ul>
                    </div>
                @empty
                    <p class="muted mb-0">No activity yet.</p>
                @endforelse
            </div>
        </section>
        <section class="card">
            <div class="card-header"><h3>Your company</h3></div>
            <div class="card-body small">
                <p class="mb-0"><strong>{{ $company->name }}</strong></p>
                <p class="muted">{{ collect([$company->city, $company->state, $company->country_code])->filter()->implode(', ') }}</p>
                <p class="mb-0">Team members: <strong>{{ $teamSize }}</strong> of {{ $company->max_users }}</p>
                <p class="mb-0">Two-step login: <strong>{{ $company->require_two_factor ? 'Required' : 'Optional' }}</strong></p>
            </div>
        </section>
    </div>
</x-layouts.portal>
