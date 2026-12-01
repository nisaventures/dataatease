<x-layouts.portal title="Orders">
    <div class="page-header">
        <div>
            <h1>Orders</h1>
            <p>Every background check your company has placed.</p>
        </div>
        @can('orders.create')
            <div class="page-actions"><a href="{{ route('portal.orders.create') }}" class="btn btn-primary"><x-icon name="plus" /> New order</a></div>
        @endcan
    </div>

    <div class="table-wrap">
        <form class="table-toolbar" method="GET" action="{{ route('portal.orders.index') }}" data-no-loading>
            <div class="segmented" role="group" aria-label="Filter by status">
                @foreach ([null => 'All', 'invited' => 'Invited', 'requested' => 'Requested', 'ongoing' => 'Ongoing', 'completed' => 'Completed'] as $key => $label)
                    <a href="{{ route('portal.orders.index', array_filter(['status' => $key, 'q' => $search])) }}" class="btn btn-sm" aria-pressed="{{ $status === ($key ?: null) ? 'true' : 'false' }}">{{ $label }}</a>
                @endforeach
            </div>
            <input type="hidden" name="status" value="{{ $status }}">
            <label class="search-box">
                <span class="sr-only">Search orders</span>
                <x-icon name="search" class="icon" />
                <input type="search" name="q" value="{{ $search }}" class="input" placeholder="Name, email or reference">
            </label>
        </form>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Applicant</th><th>Reference</th><th>Searches</th><th>Status</th><th>Ordered</th></tr></thead>
                <tbody>
                @forelse ($orders as $order)
                    <tr>
                        <td class="cell-primary"><a href="{{ route('portal.orders.show', $order) }}">{{ $order->applicant->fullName() }}</a><span class="cell-sub">{{ $order->applicant->email }}</span></td>
                        <td class="nowrap">{{ $order->reference }}@if ($order->client_reference)<span class="cell-sub">{{ $order->client_reference }}</span>@endif</td>
                        <td class="num">{{ $order->searches->count() }}</td>
                        <td><x-status-badge :status="$order->status" /></td>
                        <td class="nowrap">{{ $order->created_at->format('M j, Y') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty"><x-icon name="folder" /><h3>No orders yet</h3><p>Place your first order to invite an applicant.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $orders->links() }}
    </div>
</x-layouts.portal>
