@php $applicant = $order->applicant; @endphp
<x-layouts.ops title="Edit Report">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('ops.cases.index') }}">Work Queues</a> <span>/</span> <a href="{{ route('ops.cases.show', [$order, 'tab' => 'documents']) }}">{{ $applicant->fullName() }} · {{ $order->reference }}</a> <span>/</span> <span>Edit Report</span></div>
            <h1>Edit Report</h1>
            <p>Click any text in the report below and type to change it: headings, summary, findings, notes and the footer. When you save, the edited report becomes the PDF the client downloads, and the earlier version is kept under Files on the Documents &amp; Report tab. The order stays Completed.</p>
        </div>
        <div class="page-actions"><a href="{{ route('ops.cases.report', [$order, 'version' => $order->reportUploads->isNotEmpty() ? 'uploaded' : null]) }}" class="btn"><x-icon name="download" /> Current PDF</a></div>
    </div>

    @if ($errors->any())<div class="alert alert-danger" role="alert"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>@endif
    @if ($fromCase)
        <div class="alert alert-info"><x-icon name="info" /><span>This is the report made from the case data, without earlier edits. Saving replaces the current edited version. <a href="{{ route('ops.cases.report.edit', $order) }}">Go back to the edited version</a>.</span></div>
    @elseif ($edited)
        <div class="alert alert-info"><x-icon name="info" /><span>You are editing the current edited version of this report. <a href="{{ route('ops.cases.report.edit', [$order, 'from_case' => 1]) }}">Start over from the case data</a> to pick up changes made to the findings since then.</span></div>
    @elseif ($order->reportUploads->isNotEmpty())
        <div class="alert alert-warning"><x-icon name="alert" /><span>The client currently downloads an uploaded PDF. When you save, it is replaced by this edited report and kept as an earlier version.</span></div>
    @endif

    <form method="POST" action="{{ route('ops.cases.report.update', $order) }}" class="stack" data-report-form novalidate>
        @csrf @method('PUT')
        @foreach (\App\Support\ReportHtml::REGIONS as $region)
            <input type="hidden" name="regions[{{ $region }}]" value="" data-report-region="{{ $region }}">
        @endforeach
        <input type="hidden" name="changed" value="0" data-report-changed>

        <div class="report-toolbar card" role="toolbar" aria-label="Text formatting">
            <button type="button" class="btn btn-sm report-tool" data-report-cmd="bold" title="Bold (Ctrl+B)" aria-label="Bold"><strong>B</strong></button>
            <button type="button" class="btn btn-sm report-tool" data-report-cmd="italic" title="Italic (Ctrl+I)" aria-label="Italic"><em>I</em></button>
            <button type="button" class="btn btn-sm report-tool" data-report-cmd="underline" title="Underline (Ctrl+U)" aria-label="Underline"><u>U</u></button>
            <span class="report-toolbar-sep" aria-hidden="true"></span>
            <button type="button" class="btn btn-sm" data-report-cmd="undo" title="Undo (Ctrl+Z)">Undo</button>
            <button type="button" class="btn btn-sm" data-report-cmd="redo" title="Redo (Ctrl+Y)">Redo</button>
            <span class="small muted report-toolbar-hint" data-report-status>Click any text to edit it.</span>
        </div>

        <div class="report-frame-wrap">
            <iframe class="report-frame" src="{{ $frameUrl }}" title="Report for {{ $applicant->fullName() }}" data-report-frame></iframe>
        </div>

        <section class="card">
            <div class="card-header"><h3>Save the Edited Report</h3></div>
            <div class="card-body">
                <x-field name="reason" label="What Was Changed" id="report-reason" required maxlength="500" hint="Kept in the case history, for example: “Corrected the summary wording.”" />
                <p class="small muted mb-0">The PDF for each search, on its own page, is not changed. Page breaks and the FCRA Summary of Rights pages are added to the PDF as before.</p>
            </div>
            <div class="card-footer row-between">
                <a href="{{ route('ops.cases.show', [$order, 'tab' => 'documents']) }}" class="btn btn-ghost">Cancel</a>
                <button type="submit" class="btn btn-primary"><x-icon name="check" /> Save Report</button>
            </div>
        </section>
    </form>
</x-layouts.ops>
