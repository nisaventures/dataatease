<div class="consent-text" tabindex="0" aria-label="{{ $page->consent['title'] ?? $page->title }}">{{ $form->text($page->consent['body'] ?? '') }}</div>
<p class="xsmall muted mt-1">{{ $page->consent['title'] ?? '' }}</p>
<form method="POST" action="{{ $ctx->route('page.save', ['page' => $page->key]) }}">
    @csrf
    @if ($signed)
        <div class="alert alert-success mt-2"><x-icon name="check-circle" /><span>Accepted on {{ $signed->signed_at->appDateTime() }}@if ($signed->copy_requested) · Free copy of the report requested @endif.</span></div>
    @else
        <div class="stack mt-2">
            @if ($showCopyRequest)
                <label class="check copy-request"><input type="checkbox" name="copy_requested" value="1" @checked(old('copy_requested', $copyDefault ?? false))>
                    <span>{{ $ctx->isApplicant() ? 'Please send me a free copy of any consumer report obtained about me.' : 'The applicant asks for a free copy of any consumer report obtained about them.' }}<span class="hint d-block">Available to residents of {{ $copyStates }}.</span></span></label>
            @endif
            <label class="check"><input type="checkbox" name="acknowledge" value="1" required> {{ $ctx->isApplicant() ? 'I have read and understand this.' : 'The applicant has read and understands this.' }}</label>
        </div>
    @endif
    @include('application._nav', ['label' => 'Continue'])
</form>
