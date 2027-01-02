<x-layouts.portal title="Reorder">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('portal.orders.index') }}">Orders</a> <span>/</span> <a href="{{ route('portal.orders.create') }}">New Order</a> <span>/</span> <span>Reorder</span></div>
            <h1>Reorder</h1>
            <p>Order again for an applicant you have screened before. Find the earlier order, then choose the searches: the applicant's details and answers are reused, so only what is missing and a new signed authorization are needed.</p>
        </div>
    </div>

    {{-- Round 26: matches appear as you type (name, email, Order ID or your reference). --}}
    <div class="table-wrap">
        <form class="table-toolbar" method="GET" action="{{ route('portal.orders.reorder') }}" data-no-loading data-live-search="#reorder-results">
            <label class="search-box reorder-search">
                <span class="sr-only">Find the Earlier Order</span>
                <x-icon name="search" class="icon" />
                <input type="search" name="q" value="{{ $search }}" class="input" placeholder="Start typing a name, email or Order ID" autocomplete="off" autofocus>
            </label>
        </form>
        <div id="reorder-results" aria-live="polite">
            <div class="table-scroll">
                <table class="table">
                    <thead><tr><th>Applicant</th><th>Order ID</th><th>Searches</th><th>Status</th><th><span class="sr-only">Reorder</span></th></tr></thead>
                    <tbody>
                    @forelse ($orders as $order)
                        <tr>
                            <td class="cell-primary"><a href="{{ route('portal.orders.reorder.show', $order) }}">{{ $order->applicant->fullName() }}</a><span class="cell-sub">{{ $order->applicant->email }}</span></td>
                            <td class="nowrap"><a href="{{ route('portal.orders.reorder.show', $order) }}">{{ $order->reference }}</a><span class="cell-sub">Ordered {{ $order->created_at->appDate() }}</span></td>
                            <td><div class="type-list">@foreach ($order->searches as $s)<span class="type-chip">{{ $s->product->name }}</span>@endforeach</div></td>
                            <td><x-status-badge :status="$order->status" /></td>
                            <td class="text-right"><a href="{{ route('portal.orders.reorder.show', $order) }}" class="btn btn-sm"><x-icon name="refresh" /> Reorder</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="empty"><x-icon name="search" />@if ($search !== '')<h3>No Matching Orders</h3><p>No order matches “{{ $search }}”. Check the spelling, or search by Order ID.</p>@else<h3>No Orders Yet</h3><p>Orders you place appear here to reorder.</p>@endif</div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if ($search === '' && $orders->count() === 20)<p class="small muted table-note">Showing your 20 most recent orders. Type to find an older one.</p>@endif
        </div>
    </div>
</x-layouts.portal>
