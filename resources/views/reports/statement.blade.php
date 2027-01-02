@php use App\Support\Money; @endphp
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Statement</title>
<style>
    @page { margin: 46px; }
    body { font-family: "DejaVu Sans", Helvetica, Arial, sans-serif; font-size: 9pt; color: #1d1d24; }
    .brand { font-size: 15pt; font-weight: bold; } .brand span { color: #D4418E; }
    h1 { font-size: 15pt; margin: 14px 0 2px; } .muted { color: #666; }
    table { width: 100%; border-collapse: collapse; margin-top: 12px; }
    th { text-align: left; font-size: 7.5pt; text-transform: uppercase; color: #555; border-bottom: 1.5px solid #1d1d24; padding: 5px; }
    td { padding: 5px; border-bottom: 1px solid #e3e3e3; } .r, th.r { text-align: right; white-space: nowrap; }
    .sum td { font-weight: bold; border-top: 1.5px solid #1d1d24; }
</style></head>
<body>
@include('reports._brand')
<h1>Statement of Account</h1>
<div class="muted">{{ $company->legal_name ?: $company->name }} · Issued {{ $generatedAt->appDate() }} · Last 12 months</div>
<table>
    <thead><tr><th>Date</th><th>Document</th><th>Due</th><th class="r">Amount</th><th class="r">Paid</th><th class="r">Balance</th></tr></thead>
    <tbody>
    @foreach ($invoices as $inv)
        <tr><td>{{ $inv->issue_date?->appDate() }}</td><td>{{ $inv->isCredit() ? 'Credit memo' : 'Invoice' }} {{ $inv->number }}</td><td>{{ $inv->isCredit() ? '' : $inv->due_date?->appDate() }}</td>
            <td class="r">{{ Money::format($inv->total) }}</td><td class="r">{{ (float) $inv->amount_paid ? Money::format($inv->amount_paid) : '' }}</td><td class="r">{{ $inv->isCredit() ? '' : Money::format($inv->balance()) }}</td></tr>
    @endforeach
    @if ($invoices->isEmpty())
        <tr><td colspan="6" class="muted">No invoices or credit memos in the last 12 months.</td></tr>
    @endif
    </tbody>
    <tfoot><tr class="sum"><td colspan="5" class="r">Total Outstanding</td><td class="r">{{ Money::format(Money::decimal($ageing['total'] ?? 0)) }}</td></tr></tfoot>
</table>
@if ($ageing)
<table style="width:60%">
    <thead><tr><th>Current</th><th>1–30 Days</th><th>31–60</th><th>61–90</th><th>90+</th></tr></thead>
    <tbody><tr>@foreach (['current', '1_30', '31_60', '61_90', '90_plus'] as $b)<td>{{ Money::format(Money::decimal($ageing['buckets'][$b])) }}</td>@endforeach</tr></tbody>
</table>
@endif
<p class="muted" style="margin-top:18px">{{ $profile['business_name'] }} · Employment Screening Services @if ($profile['email']) · {{ $profile['email'] }}@endif</p>
</body></html>
