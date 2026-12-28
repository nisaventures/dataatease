<div class="grid grid-2">
    <section class="card">
        <div class="card-header"><h3>Full Report</h3></div>
        <div class="card-body stack">
            @if ($order->status === 'ongoing')
                <div class="row"><a href="{{ route('ops.cases.progress-report', $order) }}" class="btn"><x-icon name="download" /> Progress Report (PDF)</a></div>
                <p class="small muted mb-0">The client can download this progress report while the order is Ongoing: every search with its status, and the findings of completed searches.</p>
            @endif
            @if ($order->status === 'completed')
                @php $editedReport = app(\App\Services\Reports::class)->editedSource($order) !== null; @endphp
                <div class="row">
                    <a href="{{ route('ops.cases.report', $order) }}" class="btn btn-primary"><x-icon name="download" /> Automatic PDF</a>
                    @can('results.edit')<a href="{{ route('ops.cases.report.edit', $order) }}" class="btn"><x-icon name="pencil" /> Edit Report</a>@endcan
                    @if ($upload = $order->reportUploads->first())
                        <a href="{{ route('ops.cases.report', [$order, 'version' => 'uploaded']) }}" class="btn"><x-icon name="download" /> {{ $editedReport ? 'Edited PDF' : 'Uploaded PDF' }}</a>
                    @endif
                </div>
                <p class="small muted mb-0">The client downloads {{ $editedReport ? 'the edited PDF' : ($order->reportUploads->first() ? 'the uploaded PDF' : 'the automatic PDF') }}.</p>
                @can('reports.upload')
                    <form method="POST" action="{{ route('ops.cases.report.upload', $order) }}" enctype="multipart/form-data" class="row">
                        @csrf
                        <x-field name="file" label="{{ $editedReport ? 'Upload a PDF instead of the edited report' : ($order->reportUploads->first() ? 'Replace uploaded PDF' : 'Upload a PDF instead (backup)') }}" type="file" accept="application/pdf" required />
                        <button type="submit" class="btn btn-sm"><x-icon name="upload" /> Upload</button>
                    </form>
                    @if ($order->reportUploads->first())
                        <form method="POST" action="{{ route('ops.cases.report.upload.remove', $order) }}" data-confirm="{{ $editedReport ? 'Remove the edited PDF? The client gets the automatic report again. The edited PDF is kept under Files.' : 'Remove the uploaded PDF? The client gets the automatic report again. The uploaded PDF is kept under Files.' }}">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-ghost"><x-icon name="trash" /> {{ $editedReport ? 'Remove Edited PDF' : 'Remove Uploaded PDF' }}</button></form>
                    @endif
                @endcan
            @else
                <p class="muted mb-0">Available when every search is completed. Each completed search has its own PDF on its page.</p>
            @endif
        </div>
    </section>
    <section class="card">
        <div class="card-header"><h3>Consents and Authorization</h3>@if ($order->consents->isNotEmpty())<a href="{{ route('ops.cases.authorization', $order) }}" class="btn btn-sm"><x-icon name="download" /> Signed Authorization PDF</a>@endif</div>
        <div class="card-body small">
            @forelse ($order->consents as $consent)
                <p class="mt-0">{{ $consent->version?->document?->title }} (v{{ $consent->version?->version }})<br><span class="muted">{{ $consent->typed_name ? 'Signed “'.$consent->typed_name.'”' : 'Accepted' }} · {{ $consent->signed_at->appDateTime() }} · IP {{ $consent->ip_address }}{{ $consent->copy_requested ? ' · Copy of report requested' : '' }}{{ $consent->on_behalf_by_id ? ' · On behalf' : '' }}</span></p>
            @empty
                <p class="muted mb-0">No consents yet.</p>
            @endforelse
            @if ($order->documents->where('category', 'signed_release')->isNotEmpty())
                <div class="alert alert-info mb-0"><x-icon name="info" /><span>Release uploaded: completed on behalf.</span></div>
            @endif
        </div>
    </section>
    <section class="card span-2">
        <div class="card-header"><h3>Files</h3></div>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>File</th><th>Type</th><th>Uploaded</th><th>By</th></tr></thead>
                <tbody>
                @forelse ($order->documents->where('category', '!=', 'report_source') as $doc)
                    <tr>
                        <td class="cell-primary"><a href="{{ route('ops.cases.document', [$order, $doc->uuid]) }}">{{ $doc->original_name }}</a><span class="cell-sub">{{ $doc->readableSize() }}</span></td>
                        <td>{{ $doc->categoryLabel() }}</td>
                        <td class="nowrap">{{ $doc->created_at->appDateTime() }}</td>
                        <td>{{ $doc->uploaded_by_type === 'applicant' ? 'Applicant' : ($doc->uploadedBy?->name ?? '—') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4"><div class="empty"><x-icon name="file" /><p>No files.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
