<x-layouts.auth :area="$area" title="Reset your password">
    <h2>Reset your password</h2>
    <p class="lede">Enter your email address, and we will send you a link to choose a new password.</p>

    <form method="POST" action="{{ $area->route('password.email') }}">
        @csrf
        <x-field name="email" label="Email address" type="email" autocomplete="username" required autofocus />
        <button type="submit" class="btn btn-primary btn-lg btn-block">Send reset link</button>
    </form>

    <div class="auth-links"><a href="{{ $area->route('login') }}">Back to sign in</a></div>
</x-layouts.auth>
