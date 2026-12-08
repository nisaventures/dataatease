<x-layouts.ops title="Reopened after invoice">
    <div class="page-header"><div><h1>Billing</h1><p>Searches reopened after they were invoiced. Decide whether the additional work should be billed.</p></div></div>
    @include('ops.billing._tabs')
    <div class="table-wrap">
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Search</th><th>Client</th><th>Original invoice</th><th>Status</th><th><span class="sr-only">Decision</span></th></tr></thead>
                <tbody>
                @forelse ($items as $item)
                    @php $s = $item['search']; @endphp
                    <tr>
                        <td class="cell-primary"><a href="{{ route('ops.cases.search', [$s->order, $s->id]) }}">{{ $s->product->name }}</a><span class="cell-sub">{{ $s->order->applicant->fullName() }} · {{ $s->order->reference }}</span></td>
                        <td>{{ $s->order->company->name }}</td>
                        <td>@if ($item['original'])<a href="{{ route('ops.billing.invoice', $item['original']) }}">{{ $item['original']->number }}</a>@else — @endif</td>
                        <td><x-status-badge :status="$s->status" /></td>
                        <td class="text-right">
                            @can('billing.manage')
                                <form method="POST" action="{{ route('ops.billing.review.decide', $s) }}" class="row">
                                    @csrf
                                    <input type="text" name="reason" class="input" placeholder="Reason" required minlength="5" aria-label="Reason">
                                    <button type="submit" name="decision" value="rebill" class="btn btn-sm btn-primary" @disabled(! $s->isCompleted()) title="{{ $s->isCompleted() ? '' : 'Available once the search is completed again' }}">Bill again</button>
                                    <button type="submit" name="decision" value="no_charge" class="btn btn-sm">No further charge</button>
                                </form>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty"><x-icon name="check-circle" /><p>No reopened work waiting for a billing decision.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.ops>
