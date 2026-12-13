<x-layouts.auth :area="$area" title="Reset Your Password">
    <h2>Reset Your Password</h2>
    <p class="lede">Enter your email address, and we will send you a link to choose a new password.</p>

    <form method="POST" action="{{ $area->route('password.email') }}">
        @csrf
        <x-field name="email" label="Email Address" type="email" autocomplete="username" required autofocus />
        <button type="submit" class="btn btn-primary btn-lg btn-block">Send Reset Link</button>
    </form>

    <div class="auth-links"><a href="{{ $area->route('login') }}">Back to sign in</a></div>
</x-layouts.auth>
