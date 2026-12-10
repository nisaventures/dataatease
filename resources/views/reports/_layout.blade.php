@php
    $applicant = $order->applicant;
    $dob = $applicant->date_of_birth ? \Carbon\Carbon::parse($applicant->date_of_birth) : null;
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $title }} · {{ $order->reference }}</title>
<style>
    @page { margin: 118px 46px 70px 46px; }
    body { font-family: "DejaVu Sans", Helvetica, Arial, sans-serif; font-size: 9.5pt; color: #1d1d24; line-height: 1.45; }
    header { position: fixed; top: -92px; left: 0; right: 0; height: 70px; border-bottom: 2px solid #D4418E; }
    header .logo { position: absolute; left: 0; top: 4px; width: 34px; }
    header .brand { position: absolute; left: 44px; top: 4px; font-size: 15pt; font-weight: bold; letter-spacing: .5px; color: #1d1d24; }
    header .brand span { color: #D4418E; }
    header .sub { position: absolute; left: 44px; top: 30px; font-size: 8pt; color: #555; }
    header .doc { position: absolute; right: 0; top: 4px; text-align: right; font-size: 8pt; color: #555; }
    header .doc strong { display: block; font-size: 10.5pt; color: #1d1d24; }
    footer { position: fixed; bottom: -48px; left: 0; right: 0; height: 36px; border-top: 1px solid #ccc; font-size: 7pt; color: #666; }
    footer .conf { position: absolute; left: 0; top: 6px; width: 78%; }
    h1 { font-size: 16pt; margin: 0 0 4px; color: #1d1d24; }
    h2 { font-size: 11.5pt; margin: 18px 0 6px; padding: 6px 10px; background: #f4eef3; border-left: 4px solid #D4418E; color: #1d1d24; }
    h3 { font-size: 10pt; margin: 12px 0 4px; color: #1d1d24; }
    .muted { color: #666; }
    .small { font-size: 8pt; }
    table { width: 100%; border-collapse: collapse; }
    .facts td { padding: 4px 6px; vertical-align: top; border-bottom: 1px solid #eee; }
    .facts td.k { width: 26%; color: #555; }
    .grid { width: 100%; }
    .grid td { width: 50%; vertical-align: top; padding-right: 12px; }
    .summary th { text-align: left; font-size: 8pt; text-transform: uppercase; letter-spacing: .4px; color: #555; border-bottom: 1.5px solid #1d1d24; padding: 6px; }
    .summary td { padding: 7px 6px; border-bottom: 1px solid #e3e3e3; vertical-align: top; }
    .pill { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 8pt; font-weight: bold; }
    .pill-clear { background: #e5f6ec; color: #1d7a45; }
    .pill-flag { background: #fde8e8; color: #b42318; }
    .pill-neutral { background: #eef0f3; color: #444; }
    .flagbox { border: 1px solid #f3b4b4; background: #fff5f5; padding: 8px 10px; margin: 10px 0; }
    .clearbox { border: 1px solid #b9e3c8; background: #f4fbf6; padding: 8px 10px; margin: 10px 0; }
    .entry { border: 1px solid #e3e3e3; padding: 8px 10px; margin: 8px 0; page-break-inside: avoid; }
    .entry-title { font-weight: bold; margin-bottom: 4px; }
    .pre { white-space: pre-wrap; }
    .page-break { page-break-before: always; }
    .notice { text-align: center; }
    .notice img { height: 590pt; width: auto; }
    .legal { font-size: 7.5pt; color: #555; border-top: 1px solid #ddd; margin-top: 18px; padding-top: 8px; }
</style>
</head>
<body>
<header>
    <img class="logo" src="{{ resource_path('reports/logo.png') }}" alt="">
    <div class="brand">DATA <span>@</span> EASE</div>
    <div class="sub">Employment Screening Services · dataatease.com</div>
    <div class="doc"><strong>{{ $title }}</strong>Order ID {{ $order->reference }}<br>{{ $applicant->fullName() }}</div>
</header>
<footer>
    <div class="conf">CONFIDENTIAL. This consumer report contains personal information protected by the Fair Credit Reporting Act and state law. It may be used only for the permissible purpose for which it was requested and must not be shared with anyone else. Generated {{ $generatedAt->appDateTime() }} {{ $generatedAt->format('T') }} (Atlanta time).</div>
</footer>

<table class="grid">
    <tr>
        <td>
            <table class="facts">
                <tr><td class="k">Applicant</td><td><strong>{{ $applicant->fullName() }}</strong></td></tr>
                @if ($applicant->other_names)<tr><td class="k">Other names</td><td>{{ $applicant->other_names }}</td></tr>@endif
                <tr><td class="k">Date of birth</td><td>{{ $dob ? \App\Support\DateFormat::maskedYearOnly($dob) : 'Not provided' }}</td></tr>
                <tr><td class="k">{{ $applicant->national_id_type === 'ssn' ? 'SSN' : 'ID number' }}</td><td>{{ $applicant->maskedNationalId() ?? 'Not provided' }}</td></tr>
            </table>
        </td>
        <td>
            <table class="facts">
                <tr><td class="k">Client</td><td>{{ $order->company->name }}</td></tr>
                @if ($order->bundle_id && $order->bundle)<tr><td class="k">Cluster</td><td>{{ $order->bundle->name }}</td></tr>@endif
                @if ($order->client_reference)<tr><td class="k">Client reference</td><td>{{ $order->client_reference }}</td></tr>@endif
                <tr><td class="k">Ordered</td><td>{{ $order->created_at->appDate() }}</td></tr>
                <tr><td class="k">{{ $order->completed_at ? 'Completed' : 'Status' }}</td><td>{{ $order->completed_at ? $order->completed_at->appDate() : ($order->status === 'cancelled' ? 'Canceled' : ucfirst($order->status)) }}</td></tr>
            </table>
        </td>
    </tr>
</table>

@yield('content')

<div class="legal">
    Data At Ease, a consumer reporting agency, prepared this report at the request of {{ $order->company->name }} for employment purposes, with the applicant's written authorization.
    Information comes from public records and from the sources listed, as available on the dates shown. Users of this report must comply with the Fair Credit Reporting Act,
    including the pre-adverse and adverse action requirements, and with applicable state and local laws. For questions about this report, contact assistance@dataatease.com.
</div>

@yield('appendix')
</body>
</html>
