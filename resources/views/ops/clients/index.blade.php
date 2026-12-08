<x-layouts.ops title="Clients">
    <div class="page-header">
        <div>
            <h1>Clients</h1>
            <p>Companies that order Employment Screening Services: their users, clusters, prices and settings.</p>
        </div>
        @can('clients.manage')
            <div class="page-actions">
                <a href="{{ route('ops.clients.create') }}" class="btn btn-primary"><x-icon name="plus" /> Add client</a>
            </div>
        @endcan
    </div>

    <div class="table-wrap">
        <form class="table-toolbar" method="GET" action="{{ route('ops.clients.index') }}" data-no-loading>
            <div class="segmented" role="group" aria-label="Filter by status">
                @foreach (['active' => 'Active', 'suspended' => 'Suspended', 'closed' => 'Closed', 'all' => 'All'] as $key => $label)
                    <a href="{{ route('ops.clients.index', array_filter(['status' => $key, 'q' => $search])) }}" class="btn btn-sm" aria-pressed="{{ $status === $key ? 'true' : 'false' }}">{{ $label }}</a>
                @endforeach
            </div>
            <input type="hidden" name="status" value="{{ $status }}">
            <label class="search-box">
                <span class="sr-only">Search clients</span>
                <x-icon name="search" class="icon" />
                <input type="search" name="q" value="{{ $search }}" class="input" placeholder="Search by name or email">
            </label>
        </form>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Client</th><th>Location</th><th>Status</th><th class="text-right">Users</th><th>Two-step login</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                @forelse ($companies as $company)
                    <tr>
                        <td class="cell-primary"><a href="{{ route('ops.clients.show', $company) }}">{{ $company->name }}</a><span class="cell-sub">{{ $company->email ?: '—' }}</span></td>
                        <td>{{ collect([$company->city, $company->state, $company->country_code])->filter()->implode(', ') ?: '—' }}</td>
                        <td><span class="badge {{ $company->status === 'active' ? 'badge-completed' : ($company->status === 'suspended' ? 'badge-ongoing' : '') }}">{{ ucfirst($company->status) }}</span></td>
                        <td class="text-right num">{{ $company->active_users_count }} / {{ $company->max_users }}</td>
                        <td>{{ $company->require_two_factor ? 'Required' : 'Optional' }}</td>
                        <td class="text-right"><a href="{{ route('ops.clients.show', $company) }}" class="btn btn-sm btn-ghost">Open <x-icon name="chevron-right" /></a></td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty"><x-icon name="building" /><p>No clients match.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $companies->links() }}
    </div>
</x-layouts.ops>
