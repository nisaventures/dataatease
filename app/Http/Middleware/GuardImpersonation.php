<?php

namespace App\Http\Middleware;

use App\Support\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * While a Super Admin is signed in as a client user: ends the session when it
 * expires or the staff member signs out, turns the portal's Sign out into
 * "return to Operations", and keeps account-security pages closed.
 */
class GuardImpersonation
{
    public function handle(Request $request, Closure $next): Response
    {
        $current = Impersonation::current();
        if (! $current) {
            return $next($request);
        }

        $inPortal = $request->is('portal', 'portal/*');

        if (! Impersonation::valid()) {
            Impersonation::end($request, 'expired');

            return $inPortal && ! $request->routeIs('portal.impersonation.end')
                ? $this->backToOperations($current, "Your session as {$current['user_name']} has ended.")
                : $next($request);
        }

        if ($request->routeIs('portal.logout')) {
            Impersonation::end($request, 'returned');

            return $this->backToOperations($current, "You are no longer signed in as {$current['user_name']}.");
        }

        if ($request->routeIs(...Impersonation::BLOCKED_ROUTES)) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Not available while signed in as a client user.'], 403)
                : redirect()->route('portal.dashboard')->with('warning', 'Password, two-step login, team, and notification settings stay with the user and cannot be changed while you are signed in as them.');
        }

        return $next($request);
    }

    private function backToOperations(array $current, string $message): Response
    {
        return auth('staff')->check()
            // Round 27: back to the page the sign-in was started from, else the client's Users tab.
            ? redirect()->to(Impersonation::safeReturn($current['return_to'] ?? null) ?? route('ops.clients.show', [$current['company_id'], 'tab' => 'users']))->with('status', $message)
            : redirect()->route('ops.login');
    }
}
