@php use App\Support\Money; @endphp
<x-layouts.ops title="Ready to Bill">
    <div class="page-header"><div><h1>Billing</h1><p>Completed searches, third-party fees, and packages not yet invoiced, at the prices set when each order was placed.</p></div></div>
    @include('ops.billing._tabs')

    <form method="GET" action="{{ route('ops.billing.unbilled') }}" class="row mb-2" data-no-loading>
        <x-field name="from" label="Billing Period From" type="date" :value="$from->toDateString()" />
        <x-field name="until" label="Completed Up To" type="date" :value="$until->toDateString()" />
        <button type="submit" class="btn">Show</button>
    </form>

    @if ($changed)
        <div class="alert alert-warning" role="status"><x-icon name="alert" /><span>{{ $changed }} invoiced {{ $changed === 1 ? 'search was' : 'searches were' }} reopened or had {{ $changed === 1 ? 'its' : 'their' }} third-party fee changed after the invoice. <a href="{{ route('ops.billing.review') }}">Review Changes After Invoice</a></span></div>
    @endif
    @if ($older['count'])
        <div class="alert alert-warning" role="status"><x-icon name="alert" /><span>{{ $older['count'] }} completed {{ $older['count'] === 1 ? 'item is' : 'items are' }} still unbilled from before {{ $from->appDate() }} and {{ $older['count'] === 1 ? 'is' : 'are' }} not in this period. <a href="{{ route('ops.billing.unbilled', ['from' => $older['earliest']->format('m/d/Y'), 'until' => $until->format('m/d/Y')]) }}">Include From {{ $older['earliest']->appDate() }}</a></span></div>
    @endif

    <form method="POST" action="{{ route('ops.billing.drafts') }}" class="stack">
        @csrf
        <input type="hidden" name="from" value="{{ $from->toDateString() }}"><input type="hidden" name="until" value="{{ $until->toDateString() }}">
        @error('companies')<div class="alert alert-danger"><x-icon name="alert" /><span>{{ $message }}</span></div>@enderror
        @forelse ($rows as $row)
            <details class="card details-card">
                <summary>
                    <span class="row"><label class="check"><input type="checkbox" name="companies[]" value="{{ $row['company']->id }}" checked data-check-group="clients"><span class="sr-only">Bill {{ $row['company']->name }}</span></label> {{ $row['company']->name }}</span>
                    <span class="small"><span class="muted">{{ $row['searches']->count() }} {{ str('search')->plural($row['searches']->count()) }}@if ($row['packages']->count()) · {{ $row['packages']->count() }} {{ str('package')->plural($row['packages']->count()) }}@endif ·</span> <strong class="num">{{ Money::format(Money::decimal($row['total'])) }}</strong></span>
                </summary>
                <div class="table-scroll">
                    <table class="table">
                        <thead><tr><th>Applicant</th><th>Search</th><th>Completed</th><th class="text-right">Qty × price</th><th class="text-right">Fee</th></tr></thead>
                        <tbody>
                        @foreach ($row['packages'] as $order)
                            <tr><td class="cell-primary"><a href="{{ route('ops.cases.show', $order) }}">{{ $order->applicant->fullName() }}</a><span class="cell-sub">{{ $order->reference }}</span></td><td>Package: {{ $order->bundle?->name }}</td><td>{{ $order->completed_at?->appDate() }}</td><td class="text-right num">{{ Money::format($order->bundle_price) }}</td><td></td></tr>
                        @endforeach
                        @foreach ($row['searches'] as $s)
                            <tr>
                                <td class="cell-primary"><a href="{{ route('ops.cases.show', $s->order) }}">{{ $s->order->applicant->fullName() }}</a><span class="cell-sub">{{ $s->order->reference }}</span></td>
                                <td><a href="{{ route('ops.cases.search', [$s->order, $s->id]) }}">{{ $s->product->name }}</a>@if ($s->in_package)<span class="cell-sub">In package</span>@endif</td>
                                <td class="nowrap">{{ $s->completed_at?->appDate() }}</td>
                                <td class="text-right num">{{ $s->in_package ? '—' : $s->quantity.' × '.Money::format($s->unit_price) }}</td>
                                <td class="text-right num">{{ (float) $s->third_party_fee ? Money::format($s->third_party_fee) : '—' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @empty
            <div class="card"><div class="card-body empty"><x-icon name="check-circle" /><h3>Nothing to Bill</h3><p>All work completed from {{ $from->appDate() }} to {{ $until->appDate() }} is invoiced.</p></div></div>
        @endforelse
        @if ($rows->isNotEmpty() && auth('staff')->user()->can('billing.manage'))
            <div class="text-right"><button type="submit" class="btn btn-primary"><x-icon name="receipt" /> Create Draft Invoices for the Selected Clients</button></div>
        @endif
    </form>
</x-layouts.ops>
