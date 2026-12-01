<div class="consent-text" tabindex="0" aria-label="{{ $page->consent['title'] ?? $page->title }}">{{ $form->text($page->consent['body'] ?? '') }}</div>
<p class="xsmall muted mt-1">{{ $page->consent['title'] ?? '' }} · version {{ $page->consent['version'] ?? '' }}</p>
<form method="POST" action="{{ $ctx->route('page.save', ['page' => $page->key]) }}">
    @csrf
    @if ($signed)
        <div class="alert alert-success mt-2"><x-icon name="check-circle" /><span>Signed as “{{ $signed->typed_name }}” on {{ $signed->signed_at->format('M j, Y g:i A') }}.</span></div>
    @else
        <div class="signature-box mt-2">
            <x-field name="typed_name" label="Type your full name to sign" required autocomplete="name" inputClass="signature-input"
                     hint="Type it exactly as on the personal details page: {{ $order->applicant->first_name }} {{ $order->applicant->last_name }}." />
            <label class="check"><input type="checkbox" name="acknowledge" value="1" required> I agree that typing my name is my electronic signature and has the same effect as signing by hand.</label>
            <p class="xsmall muted mb-0">Signed {{ now()->format('F j, Y') }} · your IP address and browser are recorded with your signature.</p>
        </div>
    @endif
    @include('application._nav', ['label' => $signed ? 'Continue' : 'Sign and continue'])
</form>
