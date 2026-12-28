@php use App\Support\Money; @endphp
<x-layouts.ops title="Invoices">
    <div class="page-header"><div><h1>Billing</h1><p>Invoices and credit memos. Drafts can be edited; issued invoices are locked.</p></div></div>
    @include('ops.billing._tabs')
    <div class="table-wrap">
        <form class="table-toolbar" method="GET" action="{{ route('ops.billing.invoices') }}" data-no-loading data-live-search="#invoices-results">
            <div class="segmented" role="group" aria-label="Status">
                @foreach ([null => 'All', 'draft' => 'Drafts', 'issued' => 'Issued', 'overdue' => 'Overdue', 'partially_paid' => 'Partially Paid', 'paid' => 'Paid'] as $key => $label)
                    <a href="{{ route('ops.billing.invoices', array_filter(['status' => $key, 'client' => request('client')])) }}" class="btn btn-sm" aria-pressed="{{ $status === ($key ?: null) ? 'true' : 'false' }}">{{ $label }}</a>
                @endforeach
            </div>
            <input type="hidden" name="status" value="{{ $status }}">
            <label class="sr-only" for="client">Client</label>
            <select id="client" name="client" class="select" data-autosubmit-select>
                <option value="">All clients</option>
                @foreach ($clients as $c)<option value="{{ $c->id }}" @selected((int) request('client') === $c->id)>{{ $c->name }}</option>@endforeach
            </select>
        </form>
        <div id="invoices-results" aria-live="polite">
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Number</th><th>Client</th><th>Period</th><th>Issued</th><th>Due</th><th class="text-right">Total</th><th class="text-right">Balance</th><th>Status</th></tr></thead>
                <tbody>
                @forelse ($invoices as $inv)
                    <tr>
                        <td class="cell-primary"><a href="{{ route('ops.billing.invoice', $inv) }}">{{ $inv->label() }}</a>@if ($inv->isCredit())<span class="cell-sub">Credit memo</span>@endif</td>
                        <td>{{ $inv->company->name }}</td>
                        <td class="nowrap small">{{ $inv->period_start?->appDate() }}{{ $inv->period_end ? ' – '.$inv->period_end->appDate() : '' }}</td>
                        <td class="nowrap">{{ $inv->issue_date?->appDate() ?? '—' }}</td>
                        <td class="nowrap {{ $inv->isOverdue() ? 'text-danger' : '' }}">{{ $inv->due_date?->appDate() ?? '—' }}</td>
                        <td class="text-right num">{{ Money::format($inv->total) }}</td>
                        <td class="text-right num">{{ $inv->isDraft() || $inv->isCredit() ? '—' : Money::format($inv->balance()) }}</td>
                        <td><x-invoice-status :invoice="$inv" /></td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="empty"><x-icon name="receipt" /><p>No invoices.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $invoices->links() }}
        </div>
    </div>
</x-layouts.ops>
