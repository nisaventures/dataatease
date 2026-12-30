<div class="consent-text" tabindex="0" aria-label="{{ $page->consent['title'] ?? $page->title }}">@if (! empty($page->consent['title']))<strong>{{ $page->consent['title'] }}</strong>
@endif{{ $form->text($page->consent['body'] ?? '') }}</div>
<form method="POST" action="{{ $ctx->route('page.save', ['page' => $page->key]) }}" data-sign-form>
    @csrf
    @if ($signed)
        <div class="alert alert-success mt-2"><x-icon name="check-circle" /><span>Signed as “{{ $signed->typed_name }}” on {{ $signed->signed_at->appDateTime() }}.</span></div>
        @if ($image = \App\Support\DrawnSignature::dataUrl($signed->signature_document_id))
            <div class="signed-image"><img src="{{ $image }}" alt="Your signature"></div>
        @endif
    @else
        <div class="signature-box mt-2">
            <div class="signer-name">
                <span class="label">Applicant</span>
                <strong>{{ $order->applicant->first_name }} {{ $order->applicant->last_name }}</strong>
            </div>
            <x-field name="typed_name" label="Type Your Full Name" required autocomplete="name" inputClass="signature-input" />
            {{-- Round 25: the handwritten signature is collected for every signer; when the form is completed
                 on the applicant's behalf, the applicant signs here in the presence of the person completing it. --}}
            @unless ($ctx->isApplicant())<p class="small muted">You are completing this form on the applicant's behalf. Ask the applicant to type their full name and sign in the box below.</p>@endunless
                <div class="field {{ $errors->has('drawn_signature') ? 'has-error' : '' }}">
                    <span class="label" id="sign-pad-label">{{ $ctx->isApplicant() ? 'Sign Here' : 'Applicant Signs Here' }}<span class="req" aria-hidden="true">*</span></span>
                    <div class="sign-pad" data-sign-pad>
                        <canvas class="sign-canvas" aria-labelledby="sign-pad-label" role="img"></canvas>
                        <span class="sign-line" aria-hidden="true"></span>
                        <span class="sign-placeholder" aria-hidden="true">Sign with your finger, a stylus, or a mouse</span>
                    </div>
                    <input type="hidden" name="drawn_signature" value="" data-sign-output>
                    <div class="text-right mt-1">
                        <button type="button" class="btn btn-sm btn-ghost" data-sign-clear><x-icon name="refresh" /> Clear</button>
                    </div>
                    @error('drawn_signature')<span class="field-error">{{ $message }}</span>@enderror
                </div>
            <label class="check"><input type="checkbox" name="acknowledge" value="1" required> I confirm that the name and signature above are my electronic signature on this authorization and are as legally binding as a handwritten signature.</label>
            <p class="xsmall muted mb-0">Signed {{ now()->appDate() }} · Your IP address and browser are recorded with your signature.</p>
        </div>
    @endif
    @include('application._nav', ['label' => $signed ? 'Continue' : 'Sign and continue'])
</form>
