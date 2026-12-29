<!doctype html>
<html lang="en" data-theme="light" data-theme-fixed>
<head>
    @include('partials.head', ['title' => 'Authorization to sign'])
</head>
<body class="print-page">
<main class="print-sheet">
    <div class="row-between no-print mb-2">
        <a href="{{ $backUrl ?? route('portal.orders.show', $order) }}" class="btn btn-sm">Back</a>
        <button type="button" class="btn btn-sm btn-primary" data-print><x-icon name="download" /> Print or Save As PDF</button>
    </div>
    <x-brand />
    <h1>Employment Screening Disclosure and Authorization</h1>
    <p class="small">Requested by <strong>{{ $order->company->name }}</strong> · Order ID {{ $order->reference }}</p>

    @foreach ($pages as $page)
        <section class="print-section">
            <h2>{{ $page['consent']['title'] }}</h2>
            <div class="print-text">{{ \App\Support\Text::fill((string) $page['consent']['body'], ['{company}' => $order->company->name, '{applicant}' => $order->applicant->fullName()]) }}</div>
            @if (! empty($page['settings']['copy_request_states']))
                <p class="print-check"><span class="print-box" aria-hidden="true"></span><span>Please send me a free copy of any consumer report obtained about me. (Available to residents of {{ \App\Support\Text::stateList($page['settings']['copy_request_states']) }}.)</span></p>
            @endif
        </section>
    @endforeach

    <section class="print-section signature-lines">
        <div><span>Applicant full name (print)</span><strong>{{ $order->applicant->fullName() }}</strong></div>
        <div><span>Signature</span></div>
        <div><span>Date ({{ \App\Support\DateFormat::placeholder() }})</span></div>
    </section>
    <p class="xsmall mt-1">By signing, the applicant confirms they have read the disclosure above and authorize the Employment Screening described.</p>
</main>
</body>
</html>
