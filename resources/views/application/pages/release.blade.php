@php $applicantName = $order->applicant->first_name.' '.$order->applicant->last_name; @endphp
<div class="alert alert-info">
    <x-icon name="info" />
    <div class="alert-body">
        <p>Because you are completing this form for the applicant, Data At Ease requires an Employment Screening authorization signed by the applicant.</p>
        <p>The applicant can sign on this screen, or you can upload a scan or photo of a signed paper copy.@unless ($ctx->isApplicant()) <a href="{{ $ctx->releaseUrl() }}" target="_blank" rel="noopener">Print a blank authorization for the applicant to sign</a>.@endunless</p>
    </div>
</div>

@if ($documents->isNotEmpty())
    {{-- A signed authorization is on file: show it, allow another upload, and continue. --}}
    @include('application.pages._uploads', ['categories' => ['signed_release' => 'Signed authorization']])
    <form method="POST" action="{{ $ctx->route('page.save', ['page' => $page->key]) }}">
        @csrf
        <label class="check mt-2"><input type="checkbox" name="confirm" value="1" required> I confirm the applicant personally signed this authorization.</label>
        @include('application._nav')
    </form>
@else
    <fieldset class="mode-switch mb-2" data-panel-switch>
        <legend class="label">How Will the Applicant Sign?</legend>
        <div class="option-grid">
            <label class="option"><input type="radio" name="release_method" value="sign" @checked(old('release_method', 'sign') === 'sign')>
                <span class="option-text"><span class="option-title">Sign on This Screen</span><span class="option-sub">The applicant is with you and signs with a finger, stylus or mouse.</span></span></label>
            <label class="option"><input type="radio" name="release_method" value="upload" @checked(old('release_method') === 'upload')>
                <span class="option-text"><span class="option-title">Upload a Signed Copy</span><span class="option-sub">The applicant signed the printed authorization.</span></span></label>
        </div>
    </fieldset>

    <div data-switch-panel="sign">
        <div class="consent-text" tabindex="0" aria-label="Authorization text">@foreach ($order->authorizationPages() as $auth)<strong>{{ $auth['consent']['title'] }}</strong>
{{ $form->text($auth['consent']['body']) }}

@endforeach</div>
        <form method="POST" action="{{ $ctx->route('page.release-sign', ['page' => $page->key]) }}" data-sign-form>
            @csrf
            <input type="hidden" name="release_method" value="sign">
            @php($releaseCopyStates = $order->authorizationPages()->flatMap(fn ($a) => $a['settings']['copy_request_states'] ?? [])->unique()->values()->all())
            @if ($releaseCopyStates)
                <label class="check copy-request mt-2"><input type="checkbox" name="copy_requested" value="1" @checked(old('copy_requested'))>
                    <span>The applicant asks for a free copy of any consumer report obtained about them.<span class="hint d-block">Available to residents of {{ \App\Support\Text::stateList($releaseCopyStates) }}.</span></span></label>
            @endif
            <div class="signature-box mt-2">
                <div class="signer-name">
                    <span class="label">Applicant</span>
                    <strong>{{ $applicantName }}</strong>
                </div>
                <x-field name="typed_name" label="Applicant's Full Name" required autocomplete="off" inputClass="signature-input"
                         hint="Typed by the applicant, exactly as shown above: {{ \App\Support\Text::sentenceEnd($applicantName) }}" />
                <div class="field {{ $errors->has('drawn_signature') ? 'has-error' : '' }}">
                    <span class="label" id="sign-pad-label">Applicant's Signature<span class="req" aria-hidden="true">*</span></span>
                    <div class="sign-pad" data-sign-pad>
                        <canvas class="sign-canvas" aria-labelledby="sign-pad-label" aria-describedby="sign-pad-hint" role="img"></canvas>
                        <span class="sign-line" aria-hidden="true"></span>
                        <span class="sign-placeholder" aria-hidden="true">The applicant signs here</span>
                    </div>
                    <input type="hidden" name="drawn_signature" value="" data-sign-output>
                    <div class="row-between mt-1">
                        <span class="hint" id="sign-pad-hint">Hand the device to the applicant. The signature is added to the authorization above.</span>
                        <button type="button" class="btn btn-sm btn-ghost" data-sign-clear><x-icon name="refresh" /> Clear</button>
                    </div>
                    @error('drawn_signature')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <label class="check {{ $errors->has('witness_confirm') ? 'has-error' : '' }}"><input type="checkbox" name="witness_confirm" value="1" required> By signing, I confirm that I have read the disclosure above and authorize the Employment Screening described.</label>
                @error('witness_confirm')<span class="field-error">{{ $message }}</span>@enderror
                <p class="xsmall muted mb-0">The signed authorization is saved to the order as a PDF, with the date, time and IP address.</p>
            </div>
            @include('application._nav', ['label' => 'Save Signed Authorization'])
        </form>
    </div>

    <div data-switch-panel="upload">
        @include('application.pages._uploads', ['categories' => ['signed_release' => 'Signed authorization'], 'releaseMethod' => 'upload'])
        <form method="POST" action="{{ $ctx->route('page.save', ['page' => $page->key]) }}">
            @csrf
            <input type="hidden" name="release_method" value="upload">
            <label class="check mt-2"><input type="checkbox" name="confirm" value="1" required> I confirm the applicant personally signed this authorization.</label>
            @include('application._nav')
        </form>
    </div>
@endif
