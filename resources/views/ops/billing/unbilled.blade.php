@php use App\Support\Money; @endphp
<x-layouts.ops title="Ready to bill">
    <div class="page-header"><div><h1>Billing</h1><p>Completed searches, third-party fees, and clusters not yet invoiced, at the prices set when each order was placed.</p></div></div>
    @include('ops.billing._tabs')

    <form method="GET" action="{{ route('ops.billing.unbilled') }}" class="row mb-2" data-no-loading>
        <x-field name="from" label="Billing period from" type="date" :value="$from->toDateString()" />
        <x-field name="until" label="Completed up to" type="date" :value="$until->toDateString()" />
        <button type="submit" class="btn">Show</button>
    </form>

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
                        <thead><tr><th>Search</th><th>Applicant</th><th>Completed</th><th class="text-right">Qty × price</th><th class="text-right">Fee</th></tr></thead>
                        <tbody>
                        @foreach ($row['packages'] as $order)
                            <tr><td class="cell-primary">Cluster: {{ $order->bundle?->name }}</td><td>{{ $order->applicant->fullName() }}<span class="cell-sub">{{ $order->reference }}</span></td><td>{{ $order->completed_at?->appDate() }}</td><td class="text-right num">{{ Money::format($order->bundle_price) }}</td><td></td></tr>
                        @endforeach
                        @foreach ($row['searches'] as $s)
                            <tr>
                                <td class="cell-primary">{{ $s->product->name }}@if ($s->in_package)<span class="cell-sub">In package</span>@endif</td>
                                <td><a href="{{ route('ops.cases.search', [$s->order, $s->id]) }}">{{ $s->order->applicant->fullName() }}</a><span class="cell-sub">{{ $s->order->reference }}</span></td>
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
            <div class="card"><div class="card-body empty"><x-icon name="check-circle" /><h3>Nothing to bill</h3><p>All completed work up to {{ $until->appDate() }} is invoiced.</p></div></div>
        @endforelse
        @if ($rows->isNotEmpty() && auth('staff')->user()->can('billing.manage'))
            <div class="text-right"><button type="submit" class="btn btn-primary"><x-icon name="receipt" /> Create draft invoices for the selected clients</button></div>
        @endif
    </form>
</x-layouts.ops>
