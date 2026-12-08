<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\AuthArea;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Password step of sign-in. When two-step login is enabled or required the
 * user is NOT signed in yet: they are parked as "pending" in the session and
 * sent to the two-factor challenge or enrolment screen.
 */
class LoginController extends Controller
{
    public const PENDING_KEY = 'auth.pending';

    public const PENDING_TTL_SECONDS = 600;

    public function create(Request $request): View|RedirectResponse
    {
        $area = AuthArea::make($request->route('area'));

        if ($area->auth()->check()) {
            return redirect($area->home());
        }

        return view('auth.login', ['area' => $area]);
    }

    public function store(Request $request): RedirectResponse
    {
        $area = AuthArea::make($request->route('area'));

        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);
        $remember = $request->boolean('remember');

        $provider = $area->auth()->getProvider();
        $user = $provider->retrieveByCredentials(['email' => mb_strtolower($credentials['email'])]);

        if (! $user || ! $provider->validateCredentials($user, $credentials)) {
            event(new Failed($area->guard, $user, ['email' => $credentials['email']]));

            throw ValidationException::withMessages(['email' => 'The email address or password is incorrect.']);
        }

        if (! $area->accountIsUsable($user)) {
            event(new Failed($area->guard, $user, ['email' => $credentials['email']]));

            throw ValidationException::withMessages(['email' => 'This account is not active. Please contact Data At Ease.']);
        }

        $provider->rehashPasswordIfRequired($user, $credentials);

        if ($user->hasEnabledTwoFactor() || $user->requiresTwoFactor()) {
            $request->session()->put(self::PENDING_KEY, [
                'area' => $area->key,
                'id' => $user->getAuthIdentifier(),
                'remember' => $remember,
                'expires' => now()->addSeconds(self::PENDING_TTL_SECONDS)->getTimestamp(),
            ]);

            return redirect($area->route($user->hasEnabledTwoFactor() ? 'two-factor.challenge' : 'two-factor.setup'));
        }

        $area->auth()->login($user, $remember);
        $request->session()->regenerate();

        return redirect()->intended($area->home());
    }

    public function destroy(Request $request): RedirectResponse
    {
        $area = AuthArea::make($request->route('area'));

        $area->auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect($area->route('login'))->with('status', 'You have been signed out.');
    }
}
