<x-layouts.applicant title="Upload Documents" :company="$order->company->name">
    <div class="stack">
        <div>
            <h1>Upload Documents</h1>
            <p class="muted">Data At Ease is conducting your Employment Screening for {{ \App\Support\Text::sentenceEnd($order->company->name) }} Please upload the documents you were asked for. Your files go directly to Data At Ease over a secure connection.</p>
        </div>

        @if (session('received'))
            <div class="card">
                <div class="card-body">
                    <p class="mt-0"><strong>Received</strong></p>
                    <ul class="mb-0">@foreach (session('received') as $name)<li>{{ $name }}</li>@endforeach</ul>
                    <p class="small muted mb-0">You can send more files below if you need to. No further action is required otherwise.</p>
                </div>
            </div>
        @endif

        <form method="POST" action="{{ route('upload.store', $token) }}" enctype="multipart/form-data" class="card upload-card" data-no-loading data-upload-form data-max-kb="{{ config('screening.upload_max_kb') }}" data-types="{{ implode(',', config('screening.upload_mimes')) }}" data-max-files="{{ \App\Http\Controllers\CandidateUploadController::MAX_FILES }}">
            @csrf
            <div class="card-body stack">
                <x-field name="files[]" id="upload-files" label="Files" type="file" required multiple accept=".jpg,.jpeg,.png,.pdf,.heic,.webp,image/*,application/pdf" hint="Photos or PDFs, up to 10 MB each, {{ \App\Http\Controllers\CandidateUploadController::MAX_FILES }} at a time. You can choose several files at once." />
                @error('files')<p class="small text-danger mb-0">{{ $message }}</p>@enderror
                @error('files.*')<p class="small text-danger mb-0">{{ $message }}</p>@enderror
                <x-field name="note" id="upload-note" label="Anything to Add? (Optional)" type="textarea" rows="3" maxlength="2000" hint="For example, which document is which, or why one is missing." />
            </div>
            <div class="card-footer text-right"><p class="small text-danger upload-error" data-upload-error role="alert" hidden></p><button type="submit" class="btn btn-primary" data-upload-button><x-icon name="upload" /> Send Documents</button></div>
        </form>
        <p class="small muted text-center">This secure link is valid until {{ $docRequest->expires_at->appDate() }}.</p>
    </div>
</x-layouts.applicant>
