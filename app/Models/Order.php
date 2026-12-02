<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Audit;
use App\Support\BusinessDays;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * One background check for one applicant.
 * invited → requested (applicant/client submitted) → ongoing (Super Admin only) → completed.
 */
class Order extends Model
{
    use Auditable, SoftDeletes;

    public const STATUSES = ['invited', 'requested', 'ongoing', 'completed', 'cancelled'];

    protected $fillable = [
        'bundle_price', 'bundle_billing_status', 'company_id', 'applicant_id', 'status', 'fill_mode', 'assigned_to', 'form_template_version_id', 'bundle_id',
        'client_reference', 'instructions', 'submitted_at', 'requested_at', 'ongoing_at', 'completed_at', 'reopen_count',
    ];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'requested_at' => 'datetime', 'ongoing_at' => 'datetime', 'completed_at' => 'datetime', 'reopen_count' => 'integer', 'bundle_price' => 'decimal:2'];
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'assigned_to')->withTrashed();
    }

    public function notes(): HasMany
    {
        return $this->hasMany(CaseNote::class)->latest('id');
    }

    /** Uploaded full-report PDF (RP-03). */
    public function reportUploads(): MorphMany
    {
        return $this->morphMany(Document::class, 'owner')->where('category', 'report_upload')->latest('id');
    }

    /** Business days since the form was submitted (REQUESTED), until COMPLETED. Super Admin only (OP-07). */
    public function businessDays(): ?int
    {
        return $this->requested_at ? BusinessDays::between($this->requested_at, $this->completed_at ?? now()) : null;
    }

    /** Longest target turnaround among the order's searches (OP-07a), in business days. */
    public function targetDays(): ?int
    {
        $max = $this->searches->map(fn ($s) => $s->product?->turnaround_days)->filter()->max();

        return $max ? (int) $max : null;
    }

    /** success / warning / danger for the day counter. */
    public function ageTone(): string
    {
        $days = $this->businessDays() ?? 0;
        $target = $this->targetDays();
        if ($this->status === 'completed') {
            return $target && $days > $target ? 'warning' : 'success';
        }

        return match (true) {
            $target !== null && $days > $target => 'danger',
            $target !== null && $days >= $target - 1 => 'warning',
            $target === null && $days > 5 => 'danger',
            $target === null && $days > 3 => 'warning',
            default => 'success',
        };
    }

    public function isOverdue(): bool
    {
        return $this->ageTone() === 'danger' && $this->status !== 'completed';
    }

    public function hasRecordFound(): bool
    {
        return $this->searches->contains(fn ($s) => $s->record_found);
    }

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            $order->uuid ??= (string) Str::uuid();
            $order->reference ??= static::newReference();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid'; // never expose sequential ids in URLs
    }

    /** Short, unambiguous reference such as DAE-2612-7KX4P. */
    public static function newReference(): string
    {
        do {
            $ref = 'DAE-'.now()->format('ym').'-'.substr(str_shuffle(str_repeat('23456789ABCDEFGHJKLMNPQRSTUVWXYZ', 5)), 0, 5);
        } while (static::withTrashed()->where('reference', $ref)->exists());

        return $ref;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(Applicant::class);
    }

    public function createdBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function formVersion(): BelongsTo
    {
        return $this->belongsTo(FormTemplateVersion::class, 'form_template_version_id');
    }

    public function bundle(): BelongsTo
    {
        return $this->belongsTo(Bundle::class);
    }

    public function searches(): HasMany
    {
        return $this->hasMany(OrderSearch::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(ApplicantInvitation::class)->latest('id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(ApplicantEntry::class)->orderBy('sort')->orderBy('id');
    }

    public function progress(): HasMany
    {
        return $this->hasMany(FormProgress::class);
    }

    public function consents(): HasMany
    {
        return $this->hasMany(ApplicantConsent::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'owner');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(OrderMessage::class)->oldest('id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->latest('id');
    }

    /** Client data isolation: always scope client queries to their company. */
    public function scopeForCompany(Builder $query, Company|int $company): Builder
    {
        return $query->where('company_id', $company instanceof Company ? $company->id : $company);
    }

    public function isAwaitingForm(): bool
    {
        return $this->status === 'invited';
    }

    /** Clients may change the order (applicant info, searches) only until Data@Ease starts work. */
    public function isEditableByClient(): bool
    {
        return in_array($this->status, ['invited', 'requested'], true);
    }

    public function transitionTo(string $to, ?string $reason = null, ?Model $actor = null): void
    {
        $from = $this->status;
        $this->status = $to;
        $this->save();

        $this->statusHistory()->create([
            'from' => $from,
            'to' => $to,
            'actor_type' => $actor?->getMorphClass(),
            'actor_id' => $actor?->getKey(),
            'reason' => $reason,
        ]);
        Audit::event('status_changed', $this, ['from' => $from, 'to' => $to], $reason, $actor);
    }

    public function auditCompanyId(): ?int
    {
        return $this->company_id;
    }
}
