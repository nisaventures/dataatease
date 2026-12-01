<x-layouts.portal title="Dashboard">
    <div class="page-header">
        <div>
            <h1>Welcome, {{ strtok($user->name, ' ') }}</h1>
            <p>{{ $company->name }} · background screening overview</p>
        </div>
        <div class="page-actions">
            <span class="btn btn-primary" aria-disabled="true" title="Ordering arrives in Part 4"><x-icon name="plus" /> New order</span>
        </div>
    </div>

    <div class="grid grid-4 mb-2">
        @foreach (['invited' => 'Waiting for the applicant', 'requested' => 'Submitted to Data@Ease', 'ongoing' => 'Searches in progress', 'completed' => 'Reports ready'] as $status => $caption)
            <div class="card stat is-interactive">
                <x-status-badge :status="$status" />
                <div class="stat-value mt-1">0</div>
                <div class="stat-foot">{{ $caption }}</div>
            </div>
        @endforeach
    </div>

    <div class="grid grid-3">
        <section class="card span-2">
            <div class="card-header"><h3>Recent orders</h3></div>
            <div class="card-body">
                <div class="empty">
                    <x-icon name="folder" />
                    <h3>No orders yet</h3>
                    <p>Placing orders, tracking each search and downloading reports arrive in Part 4.</p>
                </div>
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
