<x-layouts.auth :area="$area" :title="$invite ? 'Welcome to Data At Ease' : 'Choose a new password'">
    <h2>{{ $invite ? 'Welcome! Please choose your password.' : 'Choose a new password' }}</h2>
    <p class="lede">Use at least 12 characters, including uppercase and lowercase letters, a number, and a symbol.</p>

    <form method="POST" action="{{ $area->route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-field name="email" label="Email address" type="email" :value="$email" autocomplete="username" required />
        <x-field name="password" label="New password" type="password" autocomplete="new-password" required />
        <x-field name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" required />
        <button type="submit" class="btn btn-primary btn-lg btn-block">{{ $invite ? 'Save password' : 'Change password' }}</button>
    </form>
</x-layouts.auth>
