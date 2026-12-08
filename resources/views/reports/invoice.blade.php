@php use App\Support\Money; $c = $invoice->company; @endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $invoice->label() }}</title>
<style>
    @page { margin: 46px 46px 70px 46px; }
    body { font-family: "DejaVu Sans", Helvetica, Arial, sans-serif; font-size: 9.5pt; color: #1d1d24; line-height: 1.45; }
    .top { width: 100%; border-bottom: 2px solid #D4418E; padding-bottom: 12px; margin-bottom: 18px; }
    .top td { vertical-align: top; }
    .brand { font-size: 16pt; font-weight: bold; letter-spacing: .5px; }
    .brand span { color: #D4418E; }
    .doc-title { font-size: 18pt; font-weight: bold; text-align: right; }
    .muted { color: #666; } .small { font-size: 8pt; }
    .parties { width: 100%; margin-bottom: 18px; }
    .parties td { width: 50%; vertical-align: top; }
    .label { font-size: 7.5pt; text-transform: uppercase; letter-spacing: .5px; color: #777; margin-bottom: 3px; }
    .facts td { padding: 2px 8px 2px 0; }
    table.lines { width: 100%; border-collapse: collapse; margin-top: 6px; }
    .lines th { text-align: left; font-size: 7.5pt; text-transform: uppercase; letter-spacing: .4px; color: #555; border-bottom: 1.5px solid #1d1d24; padding: 6px; }
    .lines td { padding: 6px; border-bottom: 1px solid #e3e3e3; vertical-align: top; }
    .r { text-align: right; white-space: nowrap; }
    table.totals { border-collapse: collapse; }
    .totals td { padding: 4px 6px; }
    .totals .grand td { font-weight: bold; font-size: 11pt; border-top: 1.5px solid #1d1d24; }
    .keep, .box { page-break-inside: avoid; }
    .box { border: 1px solid #e3e3e3; padding: 10px 12px; margin-top: 18px; }
    .paid { color: #1d7a45; font-weight: bold; } .due { color: #b42318; font-weight: bold; }
    footer { position: fixed; bottom: -46px; left: 0; right: 0; height: 30px; border-top: 1px solid #ccc; font-size: 7pt; color: #666; padding-top: 6px; }
    .draft { position: fixed; top: 300px; left: 60px; font-size: 80pt; color: rgba(212, 65, 142, .12); transform: rotate(-30deg); font-weight: bold; }
</style>
</head>
<body>
<footer>{{ $profile['footer'] }} · {{ $profile['business_name'] }}@if ($profile['tax_id']) · Tax ID {{ $profile['tax_id'] }}@endif</footer>
@if ($invoice->isDraft())<div class="draft">DRAFT</div>@endif

<table class="top"><tr>
    <td><img src="{{ resource_path('reports/logo.png') }}" alt="" style="width:30px; vertical-align: middle;"> <span class="brand">DATA<span>@</span>EASE</span>
        <div class="small muted" style="margin-top:6px; white-space: pre-line;">{{ $profile['business_name'] }}
{{ $profile['address'] }}
{{ collect([$profile['email'], $profile['phone']])->filter()->implode(' · ') }}</div></td>
    <td class="doc-title">{{ $invoice->isCredit() ? 'CREDIT MEMO' : 'INVOICE' }}<div class="small muted" style="font-weight:normal">{{ $invoice->number ?? 'Draft – not issued' }}</div></td>
</tr></table>

<table class="parties"><tr>
    <td>
        <div class="label">Bill to</div>
        <strong>{{ $c->legal_name ?: $c->name }}</strong><br>
        <span class="small">{{ collect([$c->address_line1, $c->address_line2, trim(collect([$c->city, $c->state])->filter()->implode(', ').' '.$c->postal_code), $c->country_code !== 'US' ? $c->country_code : null])->filter()->implode("\n") }}</span>
        @if ($c->email)<br><span class="small">{{ $c->email }}</span>@endif
        @if ($c->tax_id)<br><span class="small">Tax ID {{ $c->tax_id }}</span>@endif
    </td>
    <td>
        <table class="facts" style="float:right">
            <tr><td class="muted">Issue date</td><td>{{ $invoice->issue_date?->appDate() ?? '—' }}</td></tr>
            @unless ($invoice->isCredit())<tr><td class="muted">Due date</td><td>{{ $invoice->due_date?->appDate() ?? '—' }}</td></tr>@endunless
            @if ($invoice->period_start)<tr><td class="muted">Service period</td><td>{{ $invoice->period_start->appDate() }} – {{ $invoice->period_end?->appDate() }}</td></tr>@endif
            @if ($invoice->creditFor)<tr><td class="muted">For invoice</td><td>{{ $invoice->creditFor->number }}</td></tr>@endif
            <tr><td class="muted">Currency</td><td>{{ $invoice->currency }}</td></tr>
        </table>
    </td>
</tr></table>

<table class="lines">
    <thead><tr><th>Description</th><th class="r">Qty</th><th class="r">Unit price</th><th class="r">Amount</th></tr></thead>
    <tbody>
    @foreach ($invoice->lines as $line)
        <tr><td>{{ $line->description }}</td><td class="r">{{ rtrim(rtrim($line->quantity, '0'), '.') }}</td><td class="r">{{ Money::format($line->unit_price) }}</td><td class="r">{{ Money::format($line->amount) }}</td></tr>
    @endforeach
    </tbody>
</table>
<div class="keep">
<table class="totals" style="width: 45%; margin-left: 55%; margin-top: 8px;">
    <tr><td>Subtotal</td><td class="r">{{ Money::format($invoice->subtotal) }}</td></tr>
    @if ((float) $invoice->tax_rate)<tr><td>Tax ({{ rtrim(rtrim($invoice->tax_rate, '0'), '.') }}%)</td><td class="r">{{ Money::format($invoice->tax) }}</td></tr>@endif
    <tr class="grand"><td>Total</td><td class="r">{{ Money::format($invoice->total) }}</td></tr>
    @if (! $invoice->isCredit() && ! $invoice->isDraft())
        @if ((float) $invoice->amount_paid)<tr><td>Paid</td><td class="r">-{{ Money::format($invoice->amount_paid) }}</td></tr>@endif
        @foreach ($invoice->creditNotes as $cn)<tr><td>Credit {{ $cn->number }}</td><td class="r">{{ Money::format($cn->total) }}</td></tr>@endforeach
        <tr><td><strong>Balance due</strong></td><td class="r {{ (float) $invoice->balance() > 0 ? 'due' : 'paid' }}">{{ Money::format($invoice->balance()) }}</td></tr>
    @endif
</table>
</div>

@if ($invoice->notes)<div class="box"><div class="label">Note</div>{{ $invoice->notes }}</div>@endif
@if (! $invoice->isCredit() && $profile['payment_instructions'])<div class="box"><div class="label">How to pay</div><div style="white-space: pre-line">{{ $profile['payment_instructions'] }}</div><div class="small muted" style="margin-top:4px">Please quote {{ $invoice->number ?? 'the invoice number' }} with your payment.</div></div>@endif
</body>
</html>
