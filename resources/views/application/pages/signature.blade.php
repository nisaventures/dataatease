<div class="consent-text" tabindex="0" aria-label="{{ $page->consent['title'] ?? $page->title }}">{{ $form->text($page->consent['body'] ?? '') }}</div>
<p class="xsmall muted mt-1">{{ $page->consent['title'] ?? '' }}</p>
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
            <x-field name="typed_name" label="Type your full name" required autocomplete="name" inputClass="signature-input"
                     hint="Exactly as printed above: {{ $order->applicant->first_name }} {{ \App\Support\Text::sentenceEnd($order->applicant->last_name) }}" />
            @if ($ctx->isApplicant())
                <div class="field {{ $errors->has('drawn_signature') ? 'has-error' : '' }}">
                    <span class="label" id="sign-pad-label">Sign here<span class="req" aria-hidden="true">*</span></span>
                    <div class="sign-pad" data-sign-pad>
                        <canvas class="sign-canvas" aria-labelledby="sign-pad-label" aria-describedby="sign-pad-hint" role="img"></canvas>
                        <span class="sign-line" aria-hidden="true"></span>
                        <span class="sign-placeholder" aria-hidden="true">Sign with your finger, a stylus, or a mouse</span>
                    </div>
                    <input type="hidden" name="drawn_signature" value="" data-sign-output>
                    <div class="row-between mt-1">
                        <span class="hint" id="sign-pad-hint">Your handwritten signature, as you would sign on paper.</span>
                        <button type="button" class="btn btn-sm btn-ghost" data-sign-clear><x-icon name="refresh" /> Clear</button>
                    </div>
                    @error('drawn_signature')<span class="field-error">{{ $message }}</span>@enderror
                </div>
            @else
                <p class="small muted">You are completing this form on the applicant's behalf. The applicant's handwritten signature must appear on the signed release that you upload.</p>
            @endif
            <label class="check"><input type="checkbox" name="acknowledge" value="1" required> I agree that my typed name and the signature I drew above are my electronic signature and have the same effect as signing by hand.</label>
            <p class="xsmall muted mb-0">Signed {{ now()->appDate() }} · Your IP address and browser are recorded with your signature.</p>
        </div>
    @endif
    @include('application._nav', ['label' => $signed ? 'Continue' : 'Sign and continue'])
</form>
