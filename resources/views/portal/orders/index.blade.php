<x-layouts.portal title="Orders">
    <div class="page-header">
        <div>
            <h1>Orders</h1>
            <p>{{ [
                'invited' => 'Orders created and waiting for the applicant to complete their application.',
                'requested' => 'The applicant has completed their application. Data At Ease is reviewing the order.',
                'ongoing' => 'Data At Ease is working on these orders.',
                'completed' => 'Data At Ease has completed these orders. Their reports are ready.',
            ][$status] ?? 'Every Employment Screening order your company has placed.' }}</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('portal.orders.export', request()->query()) }}" class="btn"><x-icon name="download" /> Export CSV</a>
            @can('orders.create')
                <a href="{{ route('portal.orders.bulk') }}" class="btn"><x-icon name="upload" /> Upload Order</a>
                <a href="{{ route('portal.orders.create') }}" class="btn btn-primary"><x-icon name="plus" /> New Order</a>
            @endcan
        </div>
    </div>

    <div class="table-wrap">
        <form class="table-toolbar" method="GET" action="{{ route('portal.orders.index') }}" data-no-loading data-live-search="#orders-results">
            <div class="segmented" role="group" aria-label="Filter by status">
                @foreach ([null => 'All', 'invited' => 'Invited', 'requested' => 'Requested', 'ongoing' => 'Ongoing', 'completed' => 'Completed'] as $key => $label)
                    <a href="{{ route('portal.orders.index', array_filter(['status' => $key, 'q' => $search, 'sort' => $sort !== 'newest' ? $sort : null] + $filters)) }}" class="btn btn-sm" aria-pressed="{{ $status === ($key ?: null) ? 'true' : 'false' }}">{{ $label }}</a>
                @endforeach
            </div>
            <input type="hidden" name="status" value="{{ $status }}">
            <label class="search-box">
                <span class="sr-only">Search Orders</span>
                <x-icon name="search" class="icon" />
                <input type="search" name="q" value="{{ $search }}" class="input" placeholder="Name, email or Order ID">
            </label>
            <label class="sr-only" for="orders-sort">Sort By</label>
            <select id="orders-sort" name="sort" class="select sort-select" data-autosubmit-select>
                @foreach (\App\Support\OrderSort::PORTAL as $key => $label)<option value="{{ $key }}" @selected($sort === $key)>Sort: {{ $label }}</option>@endforeach
            </select>
            <details class="filters w-full" @if (array_filter($filters)) open @endif>
                <summary class="small">More Filters @if ($n = count(array_filter($filters)))<span class="badge badge-accent no-dot">{{ $n }}</span>@endif</summary>
                <div class="filters-grid">
                    <x-field name="from" label="Ordered From" type="date" :value="$filters['from'] ?? null" />
                    <x-field name="to" label="Ordered Until" type="date" :value="$filters['to'] ?? null" />
                    <x-field name="product" label="Search" type="select">
                        <option value="">Any search</option>
                        @foreach ($products as $p)<option value="{{ $p->id }}" @selected((int) ($filters['product'] ?? 0) === $p->id)>{{ $p->name }}</option>@endforeach
                    </x-field>
                    <x-field name="requester" label="Ordered By" type="select">
                        <option value="">Anyone</option>
                        @foreach ($requesters as $r)<option value="{{ $r->id }}" @selected((int) ($filters['requester'] ?? 0) === $r->id)>{{ $r->name }}</option>@endforeach
                    </x-field>
                </div>
                <div class="row"><button type="submit" class="btn btn-sm btn-primary">Apply Filters</button><a href="{{ route('portal.orders.index') }}" class="btn btn-sm btn-ghost">Reset</a></div>
            </details>
        </form>
        <div id="orders-results" aria-live="polite">
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Order ID</th><th>Applicant</th><th>Searches</th><th>Order Date</th><th>Status</th></tr></thead>
                <tbody>
                @forelse ($orders as $order)
                    <tr>
                        <td class="nowrap cell-primary"><a href="{{ route('portal.orders.show', $order) }}">{{ $order->reference }}</a>@if ($order->client_reference)<span class="cell-sub">Your Reference: {{ $order->client_reference }}</span>@endif</td>
                        <td>{{ $order->applicant->fullName() }}<span class="cell-sub">{{ $order->applicant->email }}</span></td>
                        <td><div class="type-list">@foreach ($order->searches as $s)<span class="type-chip">{{ $s->product->name }}</span>@endforeach</div></td>
                        <td class="nowrap">{{ $order->created_at->appDate() }}</td>
                        <td><x-status-badge :status="$order->status" /></td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty"><x-icon name="folder" />@if ($search || $status || array_filter($filters))<h3>No Matching Orders</h3><p>No orders match your search or filters.</p>@else<h3>No Orders Yet</h3><p>Place your first order to invite an applicant.</p>@endif</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $orders->links() }}
        </div>
    </div>
</x-layouts.portal>
