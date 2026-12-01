<x-layouts.auth :area="$area" title="Sign in">
    <h1>Welcome back</h1>
    <p class="lede">{{ $area->tagline }}.</p>

    <form method="POST" action="{{ $area->route('login.store') }}" novalidate>
        @csrf
        <x-field name="email" label="Email address" type="email" autocomplete="username" required autofocus />
        <x-field name="password" label="Password" type="password" autocomplete="current-password" required />

        <div class="row-between mb-2">
            <label class="check"><input type="checkbox" name="remember" value="1"> Keep me signed in</label>
            <a class="small" href="{{ $area->route('password.request') }}">Forgot password?</a>
        </div>

        <button type="submit" class="btn btn-primary btn-lg btn-block">Sign in</button>
    </form>
</x-layouts.auth>
