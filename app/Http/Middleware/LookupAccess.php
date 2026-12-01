<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Address lookups are for people filling a form: an applicant session or a signed-in user. */
class LookupAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $allowed = $request->session()->has('applicant.order_id')
            || auth('client')->check()
            || auth('staff')->check();

        abort_unless($allowed, 403);

        return $next($request);
    }
}
