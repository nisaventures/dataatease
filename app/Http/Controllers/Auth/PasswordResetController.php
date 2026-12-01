<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\AuthArea;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * "Forgot password" and "choose a new password" for both areas.
 * Responses never reveal whether an email address has an account.
 */
class PasswordResetController extends Controller
{
    public function request(Request $request): View
    {
        return view('auth.forgot-password', ['area' => AuthArea::make($request->route('area'))]);
    }

    public function email(Request $request): RedirectResponse
    {
        $area = AuthArea::make($request->route('area'));
        $request->validate(['email' => ['required', 'email', 'max:255']]);

        Password::broker($area->broker)->sendResetLink(['email' => mb_strtolower($request->input('email'))]);

        return back()->with('status', 'If that email address has an account, a link to reset the password has been sent.');
    }

    public function edit(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'area' => AuthArea::make($request->route('area')),
            'token' => $token,
            'email' => $request->query('email'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $area = AuthArea::make($request->route('area'));

        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::broker($area->broker)->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, string $password) {
                $user->forceFill([
                    'password' => $password,
                    'password_changed_at' => now(),
                    'remember_token' => Str::random(60),
                ])->save();

                Audit::event('password_reset', $user, actor: $user);
                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'This password reset link is invalid or has expired.']);
        }

        return redirect($area->route('login'))->with('status', 'Your password has been changed. Please sign in.');
    }
}
