<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $title }}</title>
<style>
    @page { margin: 46px 50px 60px; }
    body { font-family: "DejaVu Sans", Helvetica, Arial, sans-serif; font-size: 9.5pt; line-height: 1.5; color: #1d1d24; }
    h1 { font-size: 15pt; margin: 16px 0 2px; }
    h2 { font-size: 11pt; margin: 0 0 6px; }
    .muted { color: #555; }
    .section { border-top: 1px solid #ccc; padding-top: 12px; margin-top: 14px; }
    .body { white-space: pre-line; }
    .tick { margin-top: 8px; }
    .tick .box { font-size: 12pt; }
    .signing { page-break-inside: avoid; margin-top: 22px; }
    table.sign { width: 100%; border-collapse: collapse; }
    table.sign td.v { font-size: 10pt; font-weight: bold; }
    table.sign td { border-bottom: 1px solid #1d1d24; padding: 10px 0 4px; vertical-align: bottom; }
    table.sign td.k { width: 34%; font-size: 8pt; color: #555; }
    .sig img { height: 54px; width: auto; }
    .confirm { font-size: 8pt; margin-top: 8px; }
    .record { margin-top: 22px; font-size: 7.5pt; color: #555; border-top: 1px solid #ddd; padding-top: 8px; }
</style></head>
<body>
@include('reports._brand')
<h1>Employment Screening Disclosure and Authorization</h1>
<div class="muted">Requested by <strong>{{ $order->company->name }}</strong> · Order ID {{ $order->reference }}</div>

@foreach ($pages as $page)
    <div class="section">
        <h2>{{ $page['consent']['title'] }}</h2>
        <div class="body">{{ \App\Support\Text::fill((string) $page['consent']['body'], ['{company}' => $order->company->name, '{applicant}' => $order->applicant->fullName()]) }}</div>
        @if (! empty($page['settings']['copy_request_states']))
            <div class="tick"><span class="box">{{ $copyRequested ? '☒' : '☐' }}</span> Please send me a free copy of any consumer report obtained about me. (Available to residents of {{ \App\Support\Text::stateList($page['settings']['copy_request_states']) }}.)</div>
        @endif
    </div>
@endforeach

<div class="signing">
<table class="sign">
    <tr><td class="k">Applicant Full Name (Print)</td><td class="v">{{ $typedName }}</td></tr>
    <tr><td class="k">Signature</td><td class="sig"><img src="{{ $signature }}" alt="Signature of {{ $typedName }}"></td></tr>
    <tr><td class="k">Date ({{ \App\Support\DateFormat::placeholder() }})</td><td class="v">{{ $signedAt->appDate() }}</td></tr>
</table>
<div class="confirm">By signing, the applicant confirms they have read the disclosure above and authorize the Employment Screening described.</div>

<div class="record">
    Signed by hand on screen on {{ $signedAt->appDateTime() }} {{ $signedAt->format('T') }} (Atlanta time), in the presence of {{ $witness }}, who completed the form on the applicant's behalf.
    IP address {{ $ip }}. Document created by Data At Ease Employment Screening Services.
</div>
</div>
</body></html>
