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
                @if ($activity->isEmpty())
                    <p class="muted mb-0">No activity yet.</p>
                @else
                    <ul class="timeline small">
                        @foreach ($activity as $h)
                            <li><strong>{{ $h->order?->applicant?->fullName() }}</strong> · {{ ucfirst($h->to) }}<div class="muted xsmall">{{ $h->created_at->appDateTime() }} · {{ $h->order?->reference }}</div></li>
                        @endforeach
                    </ul>
                @endif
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
