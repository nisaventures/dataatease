@if ($openInvoices->isEmpty())
    <div class="empty"><x-icon name="check-circle" /><p>No open invoices.</p></div>
@else
    <p class="small mt-0">Balance due: <strong>{{ \App\Support\Money::format($openInvoices->sum(fn ($i) => (float) $i->balance())) }}</strong> on {{ $openInvoices->count() }} {{ str('invoice')->plural($openInvoices->count()) }}</p>
    @foreach ($openInvoices->take(6) as $invoice)
        <div class="row-between small widget-row">
            <span><a href="{{ empty($portalPreview) ? route('portal.invoices.show', $invoice) : '#main' }}"><strong>{{ $invoice->number }}</strong></a><span class="muted"> · Due {{ $invoice->due_date?->appDate() }}</span></span>
            <span class="num">{{ \App\Support\Money::format($invoice->balance()) }}</span>
        </div>
    @endforeach
@endif
