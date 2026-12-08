<?php

namespace App\Http\Middleware;

use App\Support\AuthArea;
use App\Support\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs the user out straight away if their account (or client company) has
 * been deactivated, or if a required two-step login was removed, since they
 * signed in. Usage: ->middleware('account.usable:ops')
 */
class EnsureAccountIsUsable
{
    public function handle(Request $request, Closure $next, string $areaKey): Response
    {
        $area = AuthArea::make($areaKey);
        $user = $area->auth()->user();

        // A Super Admin signed in as a client user does not use that user's two-step login.
        $twoFactorMissing = $user && $user->requiresTwoFactor() && ! $user->hasEnabledTwoFactor()
            && ! ($areaKey === 'portal' && Impersonation::active());

        if ($user && (! $area->accountIsUsable($user) || $twoFactorMissing)) {
            $area->auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect($area->route('login'))->withErrors([
                'email' => 'Your session has ended. Please sign in again.',
            ]);
        }

        return $next($request);
    }
}
