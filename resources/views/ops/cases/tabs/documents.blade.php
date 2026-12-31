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
        <div class="card-header"><h3>Consents and Authorization</h3>@if ($order->consents->isNotEmpty() || $order->documents->where('category', 'signed_release')->isNotEmpty())<a href="{{ route('ops.cases.authorization', $order) }}" class="btn btn-sm"><x-icon name="download" /> Signed Authorization PDF</a>@endif</div>
        <div class="card-body small">
            @forelse ($order->consents as $consent)
                <p class="mt-0">{{ $consent->version?->document?->title }} (v{{ $consent->version?->version }})<br><span class="muted">{{ $consent->typed_name ? 'Signed “'.$consent->typed_name.'”' : 'Accepted' }} · {{ $consent->signed_at->appDateTime() }} · IP {{ $consent->ip_address }}{{ $consent->copy_requested ? ' · Copy of report requested' : '' }}{{ $consent->on_behalf_by_id ? ' · On behalf' : '' }}</span></p>
            @empty
                <p class="muted mb-0">No consents yet.</p>
            @endforelse
            @if ($order->documents->where('category', 'signed_release')->isNotEmpty())
                <div class="alert alert-info mb-0 release-note"><x-icon name="info" /><span>Release uploaded: completed on behalf.</span></div>
            @endif
        </div>
    </section>
    <section class="card span-2" id="files">
        <div class="card-header row-between"><h3>Files</h3><span class="small muted">Choose Yes or No under Client Can See to show or hide each file in the Client Portal</span></div>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>File</th><th>Type</th><th>Client Can See</th><th>Uploaded</th><th>By</th></tr></thead>
                <tbody>
                @forelse ($order->documents->where('category', '!=', 'report_source') as $doc)
                    <tr>
                        <td class="cell-primary">@php $dl = route('ops.cases.document', [$order, $doc->uuid]); @endphp<a href="{{ \App\Support\FilePreview::canShow($doc) ? $dl.'?inline=1' : $dl }}" data-preview="{{ \App\Support\FilePreview::kind($doc) }}" data-download="{{ $dl }}" data-name="{{ $doc->original_name }}" data-meta="{{ $doc->categoryLabel() }} · {{ $doc->readableSize() }}">{{ $doc->original_name }}</a><span class="cell-sub">{{ $doc->readableSize() }}</span></td>
                        <td>{{ $doc->categoryLabel() }}</td>
                        <td>
                            @can('cases.manage')
                                <form method="POST" action="{{ route('ops.cases.documents.visibility', [$order, $doc->uuid]) }}" class="inline-form">
                                    @csrf @method('PUT')
                                    <label class="sr-only" for="vis-{{ $doc->uuid }}">Client can see {{ $doc->original_name }}</label>
                                    <select id="vis-{{ $doc->uuid }}" name="client_visible" class="select select-sm select-visibility" data-auto-submit>
                                        <option value="1" @selected($doc->visibleToClient())>Yes</option>
                                        <option value="0" @selected(! $doc->visibleToClient())>No</option>
                                    </select>
                                    <noscript><button type="submit" class="btn btn-sm">Save</button></noscript>
                                </form>
                            @else
                                {{ $doc->visibleToClient() ? 'Yes' : 'No' }}
                            @endcan
                        </td>
                        <td class="nowrap">{{ $doc->created_at->appDateTime() }}</td>
                        <td>{{ $doc->uploaded_by_type === 'applicant' ? 'Applicant' : ($doc->uploadedBy?->name ?? '—') }}@if ($doc->uploaded_by_type === 'client_user')<span class="cell-sub">Client</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty"><x-icon name="file" /><p>No files.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @can('cases.manage')
            <form method="POST" action="{{ route('ops.cases.documents.upload', $order) }}" enctype="multipart/form-data" class="card-footer upload-row">
                @csrf
                <x-field name="files[]" id="case-files" label="Upload Files" type="file" required multiple accept=".jpg,.jpeg,.png,.pdf,.heic,.webp,image/*,application/pdf" hint="Photos or PDFs, up to 10 MB each, 10 at a time." />
                <fieldset class="upload-share">
                    <legend class="label">Who Can See Them?</legend>
                    <label class="check"><input type="radio" name="share" value="client" @checked(old('share', 'client') === 'client')> The client (shown under Documents in the Client Portal)</label>
                    <label class="check"><input type="radio" name="share" value="internal" @checked(old('share') === 'internal')> Data At Ease only</label>
                </fieldset>
                <div><button type="submit" class="btn btn-primary"><x-icon name="upload" /> Upload</button></div>
            </form>
        @endcan
    </section>
    @php $docRequests = $order->documentRequests()->with('requester')->get(); @endphp
    @if ($docRequests->isNotEmpty())
        <section class="card span-2" id="document-requests">
            <div class="card-header row-between"><h3>Document Requests</h3><span class="small muted">Secure upload links sent to the candidate</span></div>
            <ul class="page-list">
                @foreach ($docRequests as $r)
                    <li>
                        <div class="w-full">
                            <strong>Sent to {{ $r->sent_to }}</strong>
                            <span class="small muted"> · {{ $r->created_at->appDateTime() }}@if ($r->requester) by {{ $r->requester->name }}@endif · valid until {{ $r->expires_at->appDate() }}</span>
                            @foreach ($r->notes ?? [] as $note)
                                <blockquote class="request-note"><span class="xsmall muted">Candidate's note, {{ \Illuminate\Support\Carbon::parse($note['at'])->appDateTime() }}</span>{{ $note['text'] }}</blockquote>
                            @endforeach
                        </div>
                        <span class="badge {{ $r->files_count ? 'badge-completed' : ($r->expires_at->isPast() ? '' : 'badge-ongoing') }}">{{ $r->status() }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
