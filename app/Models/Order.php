<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Audit;
use App\Support\BusinessDays;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One Employment Screening order for one applicant.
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

    public function documentRequests(): HasMany
    {
        return $this->hasMany(DocumentRequest::class)->latest('id');
    }

    public function hasRecordFound(): bool
    {
        return $this->searches->contains(fn ($s) => $s->record_found && ! $s->product->foundIsGood());
    }

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            $order->uuid ??= (string) Str::uuid();
            $order->reference ??= static::newReference($order->company_id);
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid'; // never expose sequential ids in URLs
    }

    /**
     * Next Order ID for a client: DAE-{client letter}-{running number}, e.g.
     * DAE-A-17. The number is taken under a row lock, so two orders placed at
     * the same moment never get the same ID.
     */
    public static function newReference(?int $companyId): string
    {
        return DB::transaction(function () use ($companyId) {
            $company = Company::query()->whereKey($companyId)->lockForUpdate()->first(['id', 'order_code', 'next_order_number']);
            if (! $company) {
                throw new \RuntimeException('An order needs a client.');
            }
            $code = $company->order_code ?: Company::codeFor($company->id);
            $n = max(1, (int) $company->next_order_number);
            while (static::withTrashed()->where('reference', 'DAE-'.$code.'-'.$n)->exists()) {
                $n++;
            }
            Company::query()->whereKey($company->id)->update(['order_code' => $code, 'next_order_number' => $n + 1]);

            return 'DAE-'.$code.'-'.$n;
        });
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

    /**
     * Disclosure and authorization pages printed on the paper authorization
     * (pages limited to some states are left out).
     *
     * @return Collection<int, array>
     */
    public function authorizationPages(): Collection
    {
        return collect($this->formVersion?->pages ?? [])
            ->filter(fn ($p) => in_array($p['type'], ['consent', 'signature'], true) && ! empty($p['consent']) && empty($p['settings']['show_for_states']))
            ->values();
    }

    /**
     * An order nobody has signed yet uses the latest consent wording (round 25): it moves to the
     * form version with the refreshed texts, when that version has the same pages. Once anything
     * is signed, the order keeps exactly the text that was signed.
     */
    public function useCurrentConsentWording(): void
    {
        $version = $this->formVersion;
        if (! $version || $this->status === 'completed' || $this->consents()->exists()) {
            return;
        }
        $latest = $version->template?->publishConsentUpdates();
        if (! $latest || $latest->id === $version->id) {
            return;
        }
        $keys = fn ($v) => collect($v->pages)->pluck('key')->all();
        if ($keys($latest) === $keys($version)) {
            $this->forceFill(['form_template_version_id' => $latest->id])->save();
            $this->unsetRelation('formVersion');
        }
    }

    /** The authorization text(s) the applicant signs: the form's signature pages (round 25), else every consent page. */
    public function releasePages(): Collection
    {
        $pages = $this->authorizationPages();
        $signed = $pages->where('type', 'signature')->values();

        return $signed->isNotEmpty() ? $signed : $pages;
    }

    public function formVersion(): BelongsTo
    {
        return $this->belongsTo(FormTemplateVersion::class, 'form_template_version_id');
    }

    /** "Your reference" typed by the client; placeholders such as "-" or "N/A" count as none. */
    protected function clientReference(): Attribute
    {
        $clean = fn (?string $v) => ($v === null || in_array(mb_strtolower(trim($v)), ['', '-', '--', '—', '–', 'n/a', 'na', 'none', 'null'], true)) ? null : trim($v);

        return Attribute::make(get: $clean, set: $clean);
    }

    /** The package chosen when the order was placed (null when searches were chosen à la carte). */
    public function bundle(): BelongsTo
    {
        return $this->belongsTo(Bundle::class)->withTrashed();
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

    /** Clients may change the order (applicant info, remove searches) only until Data At Ease starts work. */
    public function isEditableByClient(): bool
    {
        return in_array($this->status, ['invited', 'requested'], true);
    }

    /** Clients may add searches until the order is completed, also while Data At Ease works on it (Ongoing). */
    public function clientCanAddSearches(): bool
    {
        return in_array($this->status, ['invited', 'requested', 'ongoing'], true);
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
