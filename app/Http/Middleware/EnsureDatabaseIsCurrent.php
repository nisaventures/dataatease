<?php

namespace App\Http\Middleware;

use App\Support\SchemaStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After new code is uploaded, the database may still be on the previous
 * version. Instead of a 500 error:
 *  - an Owner signed in to the Operations Console sees "Update database now";
 *  - everyone else sees a short "being updated" page (HTTP 503).
 * Sign-in pages keep working so the Owner can sign in and run the update.
 */
class EnsureDatabaseIsCurrent
{
    private const ALWAYS_ALLOWED = ['ops.login', 'ops.login.store', 'ops.two-factor.*', 'ops.logout', 'ops.system.update', 'ops.password.*'];

    public function handle(Request $request, Closure $next): Response
    {
        if (SchemaStatus::isCurrent() || $request->routeIs(self::ALWAYS_ALLOWED)) {
            return $next($request);
        }

        $staff = auth('staff')->user();
        $canUpdate = $staff && $request->is('ops', 'ops/*') && rescue(fn () => $staff->hasRole('Owner', 'staff'), false, false);

        return response()->view('system.update-needed', [
            'pending' => SchemaStatus::pending(),
            'canUpdate' => $canUpdate,
            'staffArea' => $request->is('ops', 'ops/*'),
        ], 503);
    }
}
