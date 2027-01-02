<?php

namespace App\Support;

use App\Models\ClientUser;
use App\Models\StaffUser;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * "Sign in as" a client user: a Super Admin works in the Client Portal as that
 * user (for example, to set up packages or place orders the client asked us to
 * handle) without knowing their password. The staff session stays signed in;
 * the client session is opened without a sign-in event, lasts at most
 * MINUTES, and every change is recorded as made by the staff member.
 */
class Impersonation
{
    public const MINUTES = 60;

    private const KEY = 'impersonation';

    /** Portal pages that stay closed while signed in as someone else. */
    public const BLOCKED_ROUTES = [
        'portal.two-factor.setup', 'portal.two-factor.confirm', 'portal.two-factor.recovery-codes',
        'portal.team.index', 'portal.team.store', 'portal.team.update', 'portal.team.resend',
        'portal.notifications.preferences.save', 'portal.preferences.theme',
    ];

    /** @param  string|null  $returnTo  Operations Console page to go back to when the session ends (round 27) */
    public static function start(Request $request, StaffUser $staff, ClientUser $user, string $reason, ?string $returnTo = null): void
    {
        $request->session()->regenerate();
        $request->session()->put(Auth::guard('client')->getName(), $user->getKey());
        $request->session()->put(self::KEY, [
            'staff_id' => $staff->getKey(),
            'staff_name' => $staff->name,
            'user_id' => $user->getKey(),
            'user_name' => $user->name,
            'company_id' => $user->company_id,
            'company_name' => $user->company?->name,
            'started_at' => now()->getTimestamp(),
            'reason' => $reason,
            'return_to' => self::safeReturn($returnTo),
        ]);
    }

    /**
     * A page of the Operations Console on this site, or null. Never another host or area, so the
     * value cannot be used to send someone elsewhere (round 27).
     */
    public static function safeReturn(?string $url): ?string
    {
        $url = trim((string) $url);
        $root = url('ops');
        if ($url === '' || ! ($url === $root || str_starts_with($url, $root.'/') || str_starts_with($url, $root.'?')) || preg_match('/[\r\n]/', $url)) {
            return null;
        }

        return $url;
    }

    /** @return array<string, mixed>|null */
    public static function current(): ?array
    {
        if (! app()->bound('session') || ! request()->hasSession()) {
            return null;
        }

        return request()->session()->get(self::KEY);
    }

    public static function active(): bool
    {
        return self::current() !== null;
    }

    public static function expiresAt(): ?CarbonImmutable
    {
        $current = self::current();

        return $current ? CarbonImmutable::createFromTimestamp($current['started_at'], config('app.timezone'))->addMinutes(self::MINUTES) : null;
    }

    /** Still valid: same staff member signed in, still allowed, same client user, not expired. */
    public static function valid(): bool
    {
        $current = self::current();
        $staff = Auth::guard('staff')->user();

        return $current
            && $staff && $staff->getKey() === $current['staff_id'] && $staff->is_active && $staff->can('clients.sign-in-as')
            && (int) request()->session()->get(Auth::guard('client')->getName()) === (int) $current['user_id']
            && now()->lt(self::expiresAt());
    }

    /** Closes the client session (the staff session stays) and records it. */
    public static function end(Request $request, string $why = 'ended'): ?array
    {
        $current = self::current();
        if (! $current) {
            return null;
        }

        $user = ClientUser::find($current['user_id']);
        Auth::guard('client')->logout();
        $request->session()->forget(self::KEY);
        $request->session()->regenerateToken();

        if ($user) {
            Audit::event('impersonation_ended', $user, ['how' => $why], null, StaffUser::find($current['staff_id']));
        }

        return $current;
    }

    /** Label for the audit history: "Jordan Smith (signed in as Pat Lee)". */
    public static function actorName(string $staffName): string
    {
        $current = self::current();

        return $current ? "{$staffName} (signed in as {$current['user_name']})" : $staffName;
    }
}
