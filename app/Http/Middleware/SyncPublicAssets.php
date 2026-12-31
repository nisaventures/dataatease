<?php

namespace App\Http\Middleware;

use App\Support\AssetSync;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Brings public_html/data/assets up to date after an update (see AssetSync). */
class SyncPublicAssets
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET')) {
            try {
                AssetSync::ensure();
            } catch (\Throwable) {
                // Never stop a page because of this.
            }
        }

        return $next($request);
    }
}
