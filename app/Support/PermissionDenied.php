<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Round 27: a 403 for a signed-in Operations Console or Client Portal user is shown as a popup on the
 * page they came from instead of a bare error page. With no page to return to (an address typed in or
 * opened from a bookmark), or for anyone else, it returns null and the branded errors/403 page shows.
 */
final class PermissionDenied
{
    public const SESSION_KEY = 'permission_denied';

    public static function respond(HttpExceptionInterface $e, Request $request): ?RedirectResponse
    {
        if ($e->getStatusCode() !== 403 || $request->expectsJson() || ! $request->hasSession()) {
            return null;
        }
        $area = $request->is('ops', 'ops/*') ? 'ops' : ($request->is('portal', 'portal/*') ? 'portal' : null);
        if (! $area || ! auth($area === 'ops' ? 'staff' : 'client')->check()) {
            return null;
        }

        $current = $request->fullUrl();
        $root = url($area);
        $back = (string) $request->headers->get('referer');
        // Only a page of the same area on this site, and never the page that was just refused (no loops).
        if ($back !== '' && self::sameArea($back, $root) && self::withoutFragment($back) !== $current) {
            return redirect()->to($back)->with(self::SESSION_KEY, $area);
        }

        return null;
    }

    private static function sameArea(string $url, string $root): bool
    {
        return $url === $root || str_starts_with($url, $root.'/') || str_starts_with($url, $root.'?');
    }

    private static function withoutFragment(string $url): string
    {
        return explode('#', $url, 2)[0];
    }
}
