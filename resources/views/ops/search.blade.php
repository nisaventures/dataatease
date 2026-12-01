<x-layouts.ops title="Search">
    <div class="page-header">
        <div>
            <h1>Search</h1>
            <form method="GET" action="{{ route('ops.search') }}" class="row mt-1" data-no-loading>
                <label class="search-box w-auto-grow"><span class="sr-only">Search</span><x-icon name="search" class="icon" /><input type="search" name="q" value="{{ $q }}" class="input" placeholder="Name, email, reference, SSN last 4, client" autofocus></label>
                <button type="submit" class="btn btn-primary">Search</button>
            </form>
        </div>
    </div>
    @if (mb_strlen($q) >= 2)
        <div class="stack">
            <div class="table-wrap">
                <div class="table-toolbar"><strong>Cases</strong><span class="small muted">{{ $orders->count() }} found</span></div>
                <div class="table-scroll">
                    <table class="table">
                        <thead><tr><th>Applicant</th><th>Client</th><th>Status</th><th>Days</th><th>Ordered</th></tr></thead>
                        <tbody>
                        @forelse ($orders as $order)
                            <tr>
                                <td class="cell-primary"><a href="{{ route('ops.cases.show', $order) }}">{{ $order->applicant->fullName() }}</a><span class="cell-sub">{{ $order->reference }} · {{ $order->applicant->email }}</span></td>
                                <td>{{ $order->company->name }}</td>
                                <td><x-status-badge :status="$order->status" /></td>
                                <td><x-days-badge :order="$order" /></td>
                                <td class="nowrap">{{ $order->created_at->appDate() }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><div class="empty"><x-icon name="search" /><p>No cases match.</p></div></td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if ($clients->isNotEmpty())
                <div class="table-wrap">
                    <div class="table-toolbar"><strong>Clients</strong></div>
                    <div class="table-scroll"><table class="table"><tbody>
                        @foreach ($clients as $c)<tr><td class="cell-primary"><a href="{{ route('ops.clients.show', $c) }}">{{ $c->name }}</a><span class="cell-sub">{{ $c->email }}</span></td><td>{{ ucfirst($c->status) }}</td></tr>@endforeach
                    </tbody></table></div>
                </div>
            @endif
        </div>
    @endif
</x-layouts.ops>
