<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\FormatsPhone;
use App\Models\Concerns\HasNotificationSettings;
use App\Models\Concerns\HasTwoFactorAuthentication;
use Database\Factories\StaffUserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

/**
 * Data At Ease internal staff ("Super Admin") using the Operations Console.
 * Two-step login is mandatory for every staff account.
 */
class StaffUser extends Authenticatable
{
    /** @use HasFactory<StaffUserFactory> */
    use Auditable, FormatsPhone, HasFactory, HasNotificationSettings, HasRoles, HasTwoFactorAuthentication, Notifiable, SoftDeletes;

    protected string $guard_name = 'staff';

    protected $fillable = ['name', 'email', 'phone', 'password', 'is_active'];

    /** Appearance changes are preferences, not business data: not written to the audit history. */
    protected array $auditIgnore = ['theme', 'notification_settings'];

    /** No theme chosen yet: the device's last choice (or dark) applies. */
    protected $attributes = ['theme' => null];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
        ];
    }

    /** "Operations", "Operations + 2 extra" or "Custom Access", for lists and headings. */
    public function accessLabel(): string
    {
        $role = $this->roles->first()?->name;
        $extra = $this->permissions->count();
        if (! $role) {
            return 'Custom Access';
        }

        return $role.($extra && $role !== 'Owner' ? ' + '.$extra.' extra' : '');
    }

    /**
     * Which cases a notification covers when the user has not chosen: team updates go to
     * people who manage staff (Owners) for every case and to everyone else for their own
     * cases; other case events cover every case, except the daily summary.
     */
    public function defaultNotificationScope(string $event): string
    {
        if (config("notifications.events.{$event}.team")) {
            return $this->can('staff.manage') ? 'all' : 'mine';
        }

        return 'all';
    }

    /** System setting: role name (or CUSTOM_ACCESS) => whether its people must use a one-time code. Missing = required. */
    public const TWO_FACTOR_SETTING = 'staff_two_factor';

    public const CUSTOM_ACCESS = '__custom';

    /**
     * Two-step login (round 25): on for every role unless the Owner switches it off under
     * Staff & Roles. A person with Custom Access follows the "Custom Access" setting.
     */
    public function requiresTwoFactor(): bool
    {
        $policy = (array) SystemSetting::get(self::TWO_FACTOR_SETTING, []);
        $roles = $this->getRoleNames();
        if ($roles->isEmpty()) {
            return (bool) ($policy[self::CUSTOM_ACCESS] ?? true);
        }

        return $roles->contains(fn ($role) => (bool) ($policy[$role] ?? true));
    }

    /** Owners do not request or take time off (round 26): they are left out of every time off list. */
    public function takesTimeOff(): bool
    {
        return ! $this->hasRole('Owner', 'staff');
    }

    /** Staff who take time off: everyone except Owners. */
    public function scopeWhoTakeTimeOff($query)
    {
        return $query->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Owner')->where('guard_name', 'staff'));
    }

    /** Staff are asked for a code only when their role requires it (even if they set one up earlier). */
    public function asksForTwoFactor(): bool
    {
        return $this->requiresTwoFactor();
    }

    public function initials(): string
    {
        return collect(explode(' ', trim($this->name)))
            ->filter()->take(2)
            ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');
    }
}
