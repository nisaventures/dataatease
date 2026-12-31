@php use App\Support\Money; @endphp
<x-layouts.portal title="Invoices">
    <div class="page-header">
        <div><h1>Invoices</h1><p>Your invoices and credit memos from Data At Ease.</p></div>
        <div class="page-actions"><a href="{{ route('portal.invoices.statement') }}" class="btn"><x-icon name="download" /> Statement (PDF)</a></div>
    </div>
    <div class="grid grid-3 mb-2">
        <div class="card stat"><div class="stat-label"><span class="stat-icon tone-info"><x-icon name="receipt" /></span> Balance Due</div><div class="stat-value num">{{ Money::format(Money::decimal($balance['total'] ?? 0)) }}</div><div class="stat-foot">Across open invoices</div></div>
        <div class="card stat"><div class="stat-label"><span class="stat-icon tone-danger"><x-icon name="alert" /></span> Past Due</div><div class="stat-value num">{{ Money::format(Money::decimal(($balance['total'] ?? 0) - ($balance['buckets']['current'] ?? 0))) }}</div><div class="stat-foot">Please arrange payment</div></div>
    </div>
    <div class="table-wrap">
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Number</th><th>Issued</th><th>Due</th><th class="text-right">Total</th><th class="text-right">Balance</th><th class="col-fit">Status</th><th><span class="sr-only">PDF</span></th></tr></thead>
                <tbody>
                @forelse ($invoices as $inv)
                    <tr>
                        <td class="cell-primary"><a href="{{ route('portal.invoices.show', $inv->id) }}">{{ $inv->number }}</a>@if ($inv->isCredit())<span class="cell-sub">Credit memo</span>@endif</td>
                        <td class="nowrap">{{ $inv->issue_date?->appDate() }}</td>
                        <td class="nowrap {{ $inv->isOverdue() ? 'text-danger' : '' }}">{{ $inv->isCredit() ? '—' : $inv->due_date?->appDate() }}</td>
                        <td class="text-right num">{{ Money::format($inv->total) }}</td>
                        <td class="text-right num">{{ $inv->isCredit() ? '—' : Money::format($inv->balance()) }}</td>
                        <td class="col-fit"><x-invoice-status :invoice="$inv" /></td>
                        <td><a href="{{ route('portal.invoices.pdf', $inv->id) }}" class="btn btn-sm" aria-label="Download {{ $inv->number }}"><x-icon name="download" /> PDF</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty"><x-icon name="receipt" /><p>No invoices yet.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $invoices->links() }}
    </div>
</x-layouts.portal>
