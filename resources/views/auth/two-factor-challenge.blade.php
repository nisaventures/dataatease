<x-layouts.auth :area="$area" title="Two-step verification">
    <h2>Two-step verification</h2>
    <p class="lede">Enter the 6-digit code from your authenticator app.</p>

    <form method="POST" action="{{ $area->route('two-factor.verify') }}">
        @csrf
        <x-field name="code" label="Verification code" inputmode="numeric" autocomplete="one-time-code"
                 maxlength="6" input-class="input-otp" data-otp data-autosubmit autofocus />
        <div id="recovery" hidden>
            <x-field name="recovery_code" label="Recovery code" autocomplete="off" hint="Use one of the recovery codes you saved when you set up two-step verification. Each code works once." />
        </div>
        <button type="submit" class="btn btn-primary btn-lg btn-block">Verify</button>
    </form>

    <div class="auth-links">
        <button type="button" class="btn btn-ghost btn-sm" data-reveal="recovery">Use a recovery code</button>
        <a href="{{ $area->route('login') }}">Back to sign in</a>
    </div>
</x-layouts.auth>
