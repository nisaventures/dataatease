<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\FormatsPhone;
use App\Models\Concerns\HasNotificationSettings;
use App\Models\Concerns\HasTwoFactorAuthentication;
use Database\Factories\ClientUserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

/**
 * A user from a client company, signing in to the Client Portal.
 * Can only ever see data belonging to their own company.
 */
class ClientUser extends Authenticatable
{
    /** @use HasFactory<ClientUserFactory> */
    use Auditable, FormatsPhone, HasFactory, HasNotificationSettings, HasRoles, HasTwoFactorAuthentication, Notifiable, SoftDeletes;

    protected string $guard_name = 'client';

    protected $fillable = ['company_id', 'name', 'email', 'phone', 'password', 'is_active'];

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

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** Two-step login is required when the client company enforces it. */
    public function requiresTwoFactor(): bool
    {
        return (bool) $this->company?->require_two_factor;
    }

    public function initials(): string
    {
        return collect(explode(' ', trim($this->name)))
            ->filter()->take(2)
            ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');
    }

    public function auditCompanyId(): ?int
    {
        return $this->company_id;
    }
}
