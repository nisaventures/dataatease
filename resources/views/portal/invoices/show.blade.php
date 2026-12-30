@php use App\Support\Money; @endphp
<x-layouts.portal :title="$invoice->number">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('portal.invoices.index') }}">Invoices</a> <span>/</span> <span>{{ $invoice->number }}</span></div>
            <h1>{{ $invoice->isCredit() ? 'Credit memo' : 'Invoice' }} {{ $invoice->number }}</h1>
            <p class="row"><x-invoice-status :invoice="$invoice" /> Issued {{ $invoice->issue_date?->appDate() }}@unless ($invoice->isCredit()) · Due {{ $invoice->due_date?->appDate() }}@endunless</p>
        </div>
        <div class="page-actions"><a href="{{ route('portal.invoices.pdf', $invoice->id) }}" class="btn btn-primary"><x-icon name="download" /> Download PDF</a></div>
    </div>
    @if ($invoice->uploadedPdf)<div class="alert alert-info"><x-icon name="file" /><span>The full invoice is in the PDF: use Download PDF.</span></div>@endif
    <div class="grid grid-3">
        <div class="table-wrap span-2">
            <div class="table-scroll">
                <table class="table">
                    <thead><tr><th>Order ID · Applicant · Search</th><th class="text-right">Qty</th><th class="text-right">Base Price</th><th class="text-right">Third-Party Fee</th><th class="text-right">Total</th></tr></thead>
                    <tbody>
                    @foreach ($invoice->groupedLines() as $group)
                        <tr class="invoice-group"><td colspan="5">{{ $group['title'] ?? 'Other' }}</td></tr>
                        @foreach ($group['rows'] as $row)
                            <tr><td class="invoice-indent">{{ $row['name'] }}</td><td class="text-right num">{{ $row['qty'] }}</td><td class="text-right num">{{ Money::format($row['base']) }}</td><td class="text-right num">{{ (float) $row['third'] ? Money::format($row['third']) : '—' }}</td><td class="text-right num">{{ Money::format($row['total']) }}</td></tr>
                        @endforeach
                    @endforeach
                    </tbody>
                    <tfoot class="totals">
                        @if ((float) $invoice->tax_rate)<tr><td colspan="4" class="text-right">Tax</td><td class="text-right num">{{ Money::format($invoice->tax) }}</td></tr>@endif
                        <tr class="grand"><td colspan="4" class="text-right">Total</td><td class="text-right num">{{ Money::format($invoice->total) }}</td></tr>
                        @unless ($invoice->isCredit())<tr><td colspan="4" class="text-right">Balance Due</td><td class="text-right num"><strong>{{ Money::format($invoice->balance()) }}</strong></td></tr>@endunless
                    </tfoot>
                </table>
            </div>
        </div>
        <div class="stack">
            @unless ($invoice->isCredit())
                <section class="card">
                    <div class="card-header"><h3>Payments</h3></div>
                    <div class="card-body small">
                        @forelse ($invoice->payments as $p)<p class="mt-0">{{ Money::format($p->amount) }} received {{ $p->paid_on->appDate() }}@if ($p->reference) · Ref. {{ $p->reference }}@endif</p>@empty<p class="muted mt-0">No payments recorded yet.</p>@endforelse
                        @foreach ($invoice->creditNotes as $cn)<p class="mt-0">Credit memo <a href="{{ route('portal.invoices.show', $cn->id) }}">{{ $cn->number }}</a>: {{ Money::format($cn->total) }}</p>@endforeach
                    </div>
                </section>
                @if ($profile['payment_instructions'])
                    <section class="card"><div class="card-header"><h3>How to Pay</h3></div><div class="card-body small pre-wrap">{{ $profile['payment_instructions'] }}</div></section>
                @endif
            @endunless
        </div>
    </div>
</x-layouts.portal>
