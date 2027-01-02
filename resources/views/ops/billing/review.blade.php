@php use App\Support\Money; @endphp
<x-layouts.ops title="Changes After Invoice">
    <div class="page-header"><div><h1>Billing</h1><p>Invoiced searches that were reopened, or whose third-party fee changed after the invoice. Decide what to bill.</p></div></div>
    @include('ops.billing._tabs')
    {{-- Round 26: fee changes on invoiced work are listed too, so a difference is billed (or waived) and never lost. --}}
    <div class="table-wrap">
        <div class="table-scroll">
            <table class="table review-table">
                <thead><tr><th>Applicant</th><th>Search</th><th>Original Invoice</th><th>What Changed</th><th><span class="sr-only">Decision</span></th></tr></thead>
                <tbody>
                @forelse ($items as $item)
                    @php $s = $item['search']; $diff = $item['difference']; $reopened = $s->billing_status === 'reopened_after_invoice'; @endphp
                    <tr>
                        <td class="cell-primary"><a href="{{ route('ops.cases.show', $s->order) }}">{{ $s->order->applicant->fullName() }}</a><span class="cell-sub">{{ $s->order->reference }} · {{ $s->order->company->name }}</span></td>
                        <td><a href="{{ route('ops.cases.search', [$s->order, $s->id]) }}">{{ $s->product->name }}</a></td>
                        <td class="nowrap">@if ($item['original'])<a href="{{ route('ops.billing.invoice', $item['original']) }}">{{ $item['original']->number }}</a>@else — @endif</td>
                        <td>
                            <div class="review-change">
                                @if ($reopened)<span class="row">Reopened <x-status-badge :status="$s->status" /></span>@endif
                                @if ($diff > 0)<span>Third-party fee added: <strong class="num">+{{ Money::format(Money::decimal($diff)) }}</strong> not billed</span>
                                @elseif ($diff < 0)<span>Third-party fee lowered by <strong class="num">{{ Money::format(Money::decimal(-$diff)) }}</strong>: use a credit memo on the original invoice</span>@endif
                            </div>
                        </td>
                        <td>
                            @can('billing.manage')
                                <form method="POST" action="{{ route('ops.billing.review.decide', $s) }}" class="review-decision">
                                    @csrf
                                    <input type="text" name="reason" class="input" placeholder="Reason" required minlength="5" aria-label="Reason for the decision">
                                    <div class="row">
                                        @if ($reopened)<button type="submit" name="decision" value="rebill" class="btn btn-sm btn-primary" @disabled(! $s->isCompleted()) title="{{ $s->isCompleted() ? 'Bill the re-check at its price'.($diff > 0 ? ', with the fee difference' : '') : 'Available once the search is completed again' }}">Bill Again</button>@endif
                                        @if ($diff > 0)<button type="submit" name="decision" value="difference" class="btn btn-sm {{ $reopened ? '' : 'btn-primary' }}">Bill the Difference</button>@endif
                                        <button type="submit" name="decision" value="no_charge" class="btn btn-sm">No Further Charge</button>
                                    </div>
                                </form>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty"><x-icon name="check-circle" /><p>No invoiced work waiting for a billing decision.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <p class="small muted mt-2">Bill Again bills the re-check at the search's price. Bill the Difference bills only the third-party fee not billed yet. Either way a draft invoice is created for you to review and issue. If the original invoice is not paid yet, you can instead use Edit Invoice on it.</p>
</x-layouts.ops>
