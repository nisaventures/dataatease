<x-layouts.applicant title="Upload Documents" :company="$order->company->name">
    <div class="stack">
        <div class="upload-head">
            <h1>Upload Documents</h1>
            <p class="muted">Data At Ease is conducting your Employment Screening for {{ \App\Support\Text::sentenceEnd($order->company->name) }} Please upload the documents you were asked for. Your files go directly to Data At Ease over a secure connection.</p>
        </div>


        <form method="POST" action="{{ route('upload.store', $token) }}" enctype="multipart/form-data" class="card upload-card" data-no-loading data-upload-form data-note-or-files data-max-kb="{{ config('screening.upload_max_kb') }}" data-types="{{ implode(',', config('screening.upload_mimes')) }}" data-max-files="{{ \App\Http\Controllers\CandidateUploadController::MAX_FILES }}">
            @csrf
            <div class="card-body stack">
                <x-field name="files[]" id="upload-files" label="Files (Optional)" type="file" multiple accept=".jpg,.jpeg,.png,.pdf,.heic,.webp,image/*,application/pdf" hint="Photos or PDFs, up to 10 MB each, {{ \App\Http\Controllers\CandidateUploadController::MAX_FILES }} at a time. You can choose several files at once. Not needed if you only send a message." />
                @error('files')<p class="small text-danger mb-0">{{ $message }}</p>@enderror
                @error('files.*')<p class="small text-danger mb-0">{{ $message }}</p>@enderror
                <x-field name="note" id="upload-note" label="Message" type="textarea" rows="3" maxlength="2000" hint="Optional if you attach files. You can also send information here, such as a number you were asked for." />
            </div>
            <div class="card-footer text-right"><p class="small text-danger upload-error" data-upload-error role="alert" hidden></p><button type="submit" class="btn btn-primary" data-upload-button><x-icon name="upload" /> Send</button></div>
        </form>
        <p class="small muted text-center">This secure link works once and is valid until {{ $docRequest->expires_at->appDate() }}. Please send everything together.</p>
    </div>
</x-layouts.applicant>
