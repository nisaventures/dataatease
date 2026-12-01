<div class="consent-text" tabindex="0" aria-label="{{ $page->consent['title'] ?? $page->title }}">{{ $form->text($page->consent['body'] ?? '') }}</div>
<p class="xsmall muted mt-1">{{ $page->consent['title'] ?? '' }} · version {{ $page->consent['version'] ?? '' }}</p>
<form method="POST" action="{{ $ctx->route('page.save', ['page' => $page->key]) }}">
    @csrf
    @if ($signed)
        <div class="alert alert-success mt-2"><x-icon name="check-circle" /><span>Accepted on {{ $signed->signed_at->format('M j, Y g:i A') }}@if ($signed->copy_requested) · free copy of the report requested @endif.</span></div>
    @else
        <div class="stack mt-2">
            @if ($showCopyRequest)
                <label class="check"><input type="checkbox" name="copy_requested" value="1" @checked(old('copy_requested'))> California, Minnesota and Oklahoma residents: send me a free copy of my report.</label>
            @endif
            <label class="check"><input type="checkbox" name="acknowledge" value="1" required> {{ $ctx->isApplicant() ? 'I have read and understand this.' : 'The applicant has read and understands this.' }}</label>
        </div>
    @endif
    @include('application._nav', ['label' => 'Continue'])
</form>
