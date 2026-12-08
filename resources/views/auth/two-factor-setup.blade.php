<x-layouts.auth :area="$area" title="Set up two-step verification">
    <h2>Set up two-step verification</h2>
    <p class="lede">
        @if ($mandatory)
            Two-step verification is required for this account. It protects applicant data even if your password is stolen.
        @else
            Add a second step to your sign-in to keep your account secure.
        @endif
    </p>

    <ol class="small muted mb-2">
        <li>Open an authenticator app (Google Authenticator, Microsoft Authenticator, 1Password, or Authy).</li>
        <li>Scan this code or enter the setup key below.</li>
        <li>Enter the 6-digit code shown in the app.</li>
    </ol>

    <div class="qr" aria-label="QR code for your authenticator app">{!! $qrSvg !!}</div>
    <p class="hint mt-1 text-center">Setup key</p>
    <div class="secret" id="setup-key">{{ $secret }}</div>
    <div class="row mt-1 mb-2"><button type="button" class="btn btn-ghost btn-sm" data-copy="setup-key"><x-icon name="copy" /> Copy key</button></div>

    <form method="POST" action="{{ $area->route('two-factor.confirm') }}">
        @csrf
        <x-field name="code" label="6-digit code" inputmode="numeric" autocomplete="one-time-code"
                 maxlength="6" input-class="input-otp" data-otp required />
        <button type="submit" class="btn btn-primary btn-lg btn-block">Turn on and continue</button>
    </form>

    <div class="auth-links"><a href="{{ $area->route('login') }}">Cancel</a></div>
</x-layouts.auth>
