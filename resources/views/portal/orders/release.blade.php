<!doctype html>
<html lang="en" data-theme="light" data-theme-fixed>
<head>
    @include('partials.head', ['title' => 'Disclosure and Authorization'])
</head>
<body class="print-page">
<main class="print-sheet release-sheet">
    <div class="row-between no-print mb-2">
        <a href="{{ $backUrl ?? route('portal.orders.show', $order) }}" class="btn btn-sm">Back</a>
        <button type="button" class="btn btn-sm btn-primary" data-print><x-icon name="download" /> Print or Save As PDF</button>
    </div>
    {{-- Same layout as the Signed Disclosure and Authorization PDF (round 25), with lines to sign by hand. --}}
    <header class="release-head">
        <x-brand sub="Employment Screening Services" />
        <div class="release-doc"><strong>Disclosure and Authorization</strong><span>Order ID {{ $order->reference }}</span><span>{{ $order->applicant->fullName() }}</span></div>
    </header>
    <h2 class="release-title">Disclosure and Authorization</h2>
    <div class="release-text">@include('reports._release-text', ['pages' => $pages])</div>
    <section class="signature-lines">
        <div><span>Applicant Full Name (Print)</span></div>
        <div><span>Signature</span></div>
        <div><span>Date ({{ \App\Support\DateFormat::placeholder() }})</span></div>
    </section>
</main>
</body>
</html>
