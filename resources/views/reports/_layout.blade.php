@php
    $applicant = $order->applicant;
    $dob = $applicant->date_of_birth ? \Carbon\Carbon::parse($applicant->date_of_birth) : null;
    // $regions: text edited by Data At Ease on the Edit Report page replaces the generated text.
    // $editor: the same page shown on screen, inside the editor, instead of as a PDF.
    $regions ??= null;
    $editor ??= false;
    $logo = resource_path('reports/logo.png');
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
    header .logo { position: absolute; left: 0; top: 0; width: 38px; height: 38px; }
    header .brand { position: absolute; left: 48px; top: 0; font-size: 15pt; line-height: 1; font-weight: bold; color: #1d1d24; }
    header .brand span { color: #D4418E; position: relative; top: -2px; }
    header .sub { position: absolute; left: 48px; top: 27px; font-size: 8pt; line-height: 1; color: #555; }
    header .doc { position: absolute; right: 0; top: 0; text-align: right; font-size: 8pt; color: #555; }
    header .doc strong { display: block; font-size: 10.5pt; color: #1d1d24; }
    footer { position: fixed; bottom: -48px; left: 0; right: 0; height: 36px; border-top: 1px solid #ccc; font-size: 7pt; color: #666; }
    footer .conf { position: absolute; left: 0; top: 6px; width: 78%; }
    h1 { font-size: 16pt; margin: 0 0 4px; color: #1d1d24; }
    h2 { font-size: 11.5pt; margin: 18px 0 6px; padding: 3px 10px 9px; background: #f4eef3; border-left: 4px solid #D4418E; color: #1d1d24; }
    h3 { font-size: 10pt; margin: 12px 0 4px; color: #1d1d24; }
    .muted { color: #666; }
    .small { font-size: 8pt; }
    table { width: 100%; border-collapse: collapse; }
    .facts td { padding: 4px 6px; vertical-align: top; border-bottom: 1px solid #eee; }
    .facts td.k { width: 26%; color: #555; }
    .facts.qa td.k { width: 46%; } /* every search section: values start at the same place */
    .grid { width: 100%; }
    .grid td { width: 50%; vertical-align: top; padding-right: 12px; }
    .summary th { text-align: left; font-size: 8pt; text-transform: uppercase; letter-spacing: .4px; color: #555; border-bottom: 1.5px solid #1d1d24; padding: 6px; }
    .summary td { padding: 7px 6px; border-bottom: 1px solid #e3e3e3; vertical-align: top; }
    .pill { display: inline-block; padding: 2px 6px; margin-left: -6px; border-radius: 10px; font-size: 8pt; font-weight: bold; }
    .pill-clear { background: #e5f6ec; color: #1d7a45; }
    .pill-flag { background: #fde8e8; color: #b42318; }
    .pill-neutral { background: #eef0f3; color: #444; }
    .pill-draft { background: #fdf3e1; color: #8a5200; }
    .notebox.draftbox { border-color: #f0d19a; background: #fffaf0; }
    .flagbox { border: 1px solid #f3b4b4; background: #fff5f5; padding: 8px 10px; margin: 10px 0; }
    .notebox { border: 1px solid #c9d3e0; background: #f5f7fa; padding: 8px 10px; margin: 10px 0; }
    .clearbox { border: 1px solid #b9e3c8; background: #f4fbf6; padding: 8px 10px; margin: 10px 0; }
    .entry { margin: 0; page-break-inside: avoid; }
    .entry + .entry, .entry-title { margin-top: 10px; }
    .entry-title { font-weight: bold; padding: 6px 6px 4px; border-bottom: 1.5px solid #ddd; }
    .entry-sub { font-size: 7.5pt; font-weight: bold; text-transform: uppercase; letter-spacing: .06em; color: #8a2a68; padding: 8px 6px 3px; }
    .pre { white-space: pre-wrap; }
    .auth-body { font-size: 9.5pt; line-height: 1.5; margin: 10px 0 14px; }
    .auth-body p { margin: 0 0 9px; text-align: justify; }
    .auth-facts td.k { width: 24%; }
    .auth-signature { max-height: 56px; max-width: 260px; }
    .sign-lines td { height: 30px; vertical-align: bottom; }
    .sign-lines td:last-child { border-bottom: 1px solid #888; }
    .page-break { page-break-before: always; }
    .notice { text-align: center; }
    .notice img { height: 590pt; width: auto; }
    .legal { font-size: 7.5pt; line-height: 1.5; color: #444; border-top: 1px solid #ddd; margin-top: 18px; padding-top: 8px; page-break-inside: avoid; }
    .legal p { margin: 0 0 6px; text-align: justify; page-break-inside: avoid; }
    .legal strong { color: #1d1d24; }
@if ($editor)
    html { background: #e7e7ec; }
    body { box-sizing: border-box; display: flex; flex-direction: column; width: 8.5in; min-height: 11in; margin: 24px auto; padding: 40px 46px; background: #fff; box-shadow: 0 6px 30px rgba(0, 0, 0, .18); }
    header { position: relative; top: 0; margin-bottom: 26px; }
    footer { position: relative; bottom: 0; order: 2; height: auto; margin-top: 26px; }
    footer .conf { position: static; width: auto; padding-top: 6px; }
    .page-break { margin: 26px -46px; border-top: 2px dashed #c4c4cc; }
    .appendix-note { order: 3; margin: 26px -46px 0; padding: 12px 46px 0; border-top: 2px dashed #c4c4cc; color: #666; font-size: 8pt; text-align: center; }
    [data-region] { border-radius: 3px; outline: 1px dashed transparent; outline-offset: 3px; }
    [data-region]:hover { outline-color: #e7a3c6; }
    [data-region]:focus { outline: 2px solid #D4418E; }
@endif
</style>
</head>
<body>
<header>
    <img class="logo" src="{{ $editor ? 'data:image/png;base64,'.base64_encode((string) @file_get_contents($logo)) : $logo }}" alt="">
    <div class="brand">DATA<span>@</span>EASE</div>
    <div class="sub" data-region="sub">@if ($regions){!! $regions['sub'] !!}@else Employment Screening Services @endif</div>
    <div class="doc" data-region="doc">@if ($regions){!! $regions['doc'] !!}@elseif ($blank ?? false)<strong>{{ $title }}</strong>{{ $order->company->name }}<br>To be signed by the applicant @else<strong>{{ $title }}</strong>Order ID {{ $order->reference }}<br>{{ $applicant->fullName() }}@endif</div>
</header>
<footer>
    <div class="conf" data-region="footer">@if ($regions){!! $regions['footer'] !!}@else CONFIDENTIAL. This consumer report contains personal information protected by the Fair Credit Reporting Act and state law. It may be used only for the permissible purpose for which it was requested and must not be shared with anyone else. @endif</div>
</footer>

<div data-region="body">
@if ($regions)
{!! $regions['body'] !!}
@else

{{-- $compact (signed authorization): no applicant summary and no report disclaimer, so it fits one page. --}}
@unless ($compact ?? false)
<table class="grid">
    <tr>
        <td>
            <table class="facts">
                <tr><td class="k">Applicant</td><td><strong>{{ $applicant->fullName() }}</strong></td></tr>
                <tr><td class="k">Date of Birth</td><td>{{ $dob ? \App\Support\DateFormat::maskedYearOnly($dob) : 'Not provided' }}</td></tr>
                <tr><td class="k">SSN</td><td>{{ $applicant->maskedNationalId() ?? 'Not provided' }}</td></tr>
            </table>
        </td>
        <td>
            <table class="facts">
                <tr><td class="k">Client</td><td>{{ $order->company->name }}</td></tr>
                @if ($order->bundle_id && $order->bundle)<tr><td class="k">Package</td><td>{{ $order->bundle->name }}</td></tr>@endif
                <tr><td class="k">Ordered</td><td>{{ $order->created_at->appDate() }}</td></tr>
                @php $showDone = $order->completed_at && empty($progress); @endphp<tr><td class="k">{{ $showDone ? 'Completed' : 'Status' }}</td><td>{{ $showDone ? $order->completed_at->appDate() : ($order->status === 'cancelled' ? 'Canceled' : ucfirst($order->status)) }}</td></tr>
            </table>
        </td>
    </tr>
</table>
@endunless

@yield('content')

@unless ($compact ?? false)
<div class="legal">
    @foreach (\App\Support\ReportNotices::for($searches ?? $order->searches) as [$noticeLabel, $noticeText])
        <p><strong>{{ $noticeLabel }}:</strong> {{ $noticeText }}</p>
    @endforeach
</div>
@endunless
@endif
</div>

@if ($editor)
    @if (! empty($rightsPages))<div class="appendix-note">The FCRA Summary of Rights pages follow here in the PDF, unchanged.</div>@endif
@else
@yield('appendix')
@endif
</body>
</html>
