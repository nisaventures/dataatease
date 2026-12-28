<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\FormatsPhone;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * A client company that orders Employment Screening Services.
 */
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use Auditable, FormatsPhone, HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'legal_name', 'email', 'phone',
        'address_line1', 'address_line2', 'city', 'state', 'postal_code', 'country_code',
        'tax_id', 'status', 'max_users', 'require_two_factor', 'settings',
    ];

    /** Default per-client settings (managed in the Client Settings workspace). */
    public const DEFAULT_SETTINGS = [
        'notify_report_reopened' => false,
        'notify_search_completed' => true,
        'notify_order_completed' => true,
        'order_notes_required' => false, // "Notes for Data At Ease" on New Order: optional or required
    ];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'require_two_factor' => 'boolean',
            'max_users' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Company $company) {
            $company->uuid ??= (string) Str::uuid();
            $company->settings = array_merge(self::DEFAULT_SETTINGS, $company->settings ?? []);
        });
        // The client's letter code for Order IDs (DAE-A-1), fixed from its client number.
        static::created(function (Company $company) {
            if (! $company->order_code) {
                $company->forceFill(['order_code' => self::codeFor($company->id)])->saveQuietly();
            }
        });
    }

    /** Client number to letters: 1 = A … 26 = Z, 27 = AA, 28 = AB … 702 = ZZ, 703 = AAA. */
    public static function codeFor(int $number): string
    {
        $code = '';
        while ($number > 0) {
            $number--;
            $code = chr(65 + $number % 26).$code;
            $number = intdiv($number, 26);
        }

        return $code;
    }

    public function users(): HasMany
    {
        return $this->hasMany(ClientUser::class);
    }

    public function applicants(): HasMany
    {
        return $this->hasMany(Applicant::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function bundles(): HasMany
    {
        return $this->hasMany(Bundle::class);
    }

    public function clientPrices(): HasMany
    {
        return $this->hasMany(ClientPrice::class);
    }

    public function formTemplates(): HasMany
    {
        return $this->hasMany(FormTemplate::class);
    }

    /** Active users count against the client's user limit. */
    public function hasRoomForUser(): bool
    {
        return $this->users()->where('is_active', true)->count() < $this->max_users;
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'country_code', 'code');
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings, $key, self::DEFAULT_SETTINGS[$key] ?? $default);
    }

    public function auditCompanyId(): ?int
    {
        return $this->getKey();
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
