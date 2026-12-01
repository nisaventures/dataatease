<?php

namespace App\Subscribers;

use App\Support\Audit;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Request;

/**
 * Writes sign-in activity to the audit history (replaces the legacy
 * login_table).
 */
class RecordAuthenticationEvents
{
    public function handleLogin(Login $event): void
    {
        $event->user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => Request::ip(),
        ])->saveQuietly();

        Audit::event('login', $event->user, ['guard' => $event->guard], actor: $event->user);
    }

    public function handleLogout(Logout $event): void
    {
        if ($event->user) {
            Audit::event('logout', $event->user, ['guard' => $event->guard], actor: $event->user);
        }
    }

    public function handleFailed(Failed $event): void
    {
        Audit::event('login_failed', $event->user, [
            'guard' => $event->guard,
            'email' => $event->credentials['email'] ?? null,
        ], actor: $event->user);
    }

    public function handleLockout(Lockout $event): void
    {
        Audit::event('login_locked_out', null, ['email' => $event->request->input('email')]);
    }

    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'handleLogin',
            Logout::class => 'handleLogout',
            Failed::class => 'handleFailed',
            Lockout::class => 'handleLockout',
        ];
    }
}
