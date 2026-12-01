<x-layouts.auth :area="$area" :title="$invite ? 'Welcome to Data@Ease' : 'Choose a new password'">
    <h2>{{ $invite ? 'Welcome – choose your password' : 'Choose a new password' }}</h2>
    <p class="lede">Use at least 12 characters with upper and lower case letters, a number and a symbol.</p>

    <form method="POST" action="{{ $area->route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-field name="email" label="Email address" type="email" :value="$email" autocomplete="username" required />
        <x-field name="password" label="New password" type="password" autocomplete="new-password" required />
        <x-field name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" required />
        <button type="submit" class="btn btn-primary btn-lg btn-block">{{ $invite ? 'Save password' : 'Change password' }}</button>
    </form>
</x-layouts.auth>
