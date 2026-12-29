<ul class="entry-list mt-2">
    @forelse ($documents as $doc)
        <li class="entry">
            <div><strong>{{ $doc->original_name }}</strong><div class="small muted">{{ $doc->categoryLabel() }} · {{ $doc->readableSize() }}</div></div>
            <form method="POST" action="{{ $ctx->route('documents.destroy', ['page' => $page->key, 'document' => $doc->uuid]) }}" class="inline-form" data-confirm="Remove {{ $doc->original_name }}?">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-sm btn-ghost" aria-label="Remove {{ $doc->original_name }}"><x-icon name="trash" /></button>
            </form>
        </li>
    @empty
        <li class="entry entry-empty"><span class="muted">No files uploaded yet.</span></li>
    @endforelse
</ul>
<form method="POST" action="{{ $ctx->route('documents.store', ['page' => $page->key]) }}" enctype="multipart/form-data" class="card upload-card mt-2" data-no-loading data-upload-form data-max-kb="{{ config('screening.upload_max_kb') }}" data-types="{{ implode(',', config('screening.upload_mimes')) }}">
    @csrf
    @isset($releaseMethod)<input type="hidden" name="release_method" value="{{ $releaseMethod }}">@endisset
    <div class="card-body">
        <div class="form-grid">
            @if (count($categories) > 1)
                <x-field name="category" label="Type of Document" type="select" required>
                    @foreach ($categories as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-field>
            @else
                <input type="hidden" name="category" value="{{ array_key_first($categories) }}">
            @endif
            <div class="{{ count($categories) > 1 ? '' : 'span-full' }}">
                <x-field name="file" label="File" type="file" required accept=".jpg,.jpeg,.png,.pdf,.heic,.webp,image/*,application/pdf" hint="Photo or PDF, up to 10 MB" />
            </div>
        </div>
    </div>
    <div class="card-footer text-right"><p class="small text-danger upload-error" data-upload-error role="alert" hidden></p><button type="submit" class="btn" data-upload-button><x-icon name="upload" /> Upload</button></div>
</form>
