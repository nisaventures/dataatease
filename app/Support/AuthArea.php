<?php

namespace App\Support;

use App\Models\ClientUser;
use App\Models\StaffUser;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

/**
 * Describes one sign-in area of the platform.
 *
 *  - ops:    Operations Console for Data@Ease staff   (/ops,    guard "staff")
 *  - portal: Client Portal for client company users   (/portal, guard "client")
 *
 * Both areas share the same controllers and screens but never share a guard.
 */
final class AuthArea
{
    private function __construct(
        public readonly string $key,
        public readonly string $guard,
        public readonly string $broker,
        public readonly string $title,
        public readonly string $tagline,
    ) {}

    public static function make(string $key): self
    {
        return match ($key) {
            'ops' => new self('ops', 'staff', 'staff_users', 'Operations Console', 'Data@Ease staff sign in'),
            'portal' => new self('portal', 'client', 'client_users', 'Client Portal', 'Sign in to order and track background checks'),
            default => throw new InvalidArgumentException("Unknown auth area [{$key}]."),
        };
    }

    public static function fromGuard(string $guard): self
    {
        return self::make($guard === 'staff' ? 'ops' : 'portal');
    }

    public function auth(): StatefulGuard
    {
        return Auth::guard($this->guard);
    }

    public function route(string $name, array $parameters = []): string
    {
        return route("{$this->key}.{$name}", $parameters);
    }

    public function home(): string
    {
        return $this->route('dashboard');
    }

    /** Whether a signed-in account may use this area right now. */
    public function accountIsUsable(StaffUser|ClientUser|null $user): bool
    {
        // Soft-deleted accounts are never loaded by the user provider, so they arrive here as null.
        if (! $user || ! $user->is_active) {
            return false;
        }

        if ($user instanceof ClientUser) {
            return (bool) $user->company?->isActive();
        }

        return true;
    }
}
