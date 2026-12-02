<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One product (search) on an order, with the price at the time it was ordered. */
class OrderSearch extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = ['in_package', 'order_id', 'product_id', 'status', 'record_found', 'quantity', 'unit_price', 'third_party_fee', 'third_party_note',
        'assigned_to', 'started_at', 'completed_at', 'completed_by', 'reopen_count', 'billing_status'];

    protected function casts(): array
    {
        return ['unit_price' => 'decimal:2', 'third_party_fee' => 'decimal:2', 'quantity' => 'integer', 'in_package' => 'boolean', 'record_found' => 'boolean',
            'started_at' => 'datetime', 'completed_at' => 'datetime', 'reopen_count' => 'integer'];
    }

    public function results(): HasMany
    {
        return $this->hasMany(SearchResult::class)->orderBy('id');
    }

    public function activity(): HasMany
    {
        return $this->hasMany(SearchActivity::class)->latest('id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(SearchAttempt::class)->latest('attempted_at');
    }

    /** Manually uploaded PDF for this search (RP-03). */
    public function uploads(): MorphMany
    {
        return $this->morphMany(Document::class, 'owner')->where('category', 'report_upload')->latest('id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'assigned_to')->withTrashed();
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'completed_by')->withTrashed();
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    /**
     * Applicant section whose entries are verified one by one (per-entry products
     * such as employment, education, references, licences), or null.
     */
    public function entrySection(): ?string
    {
        if (! $this->product->per_entry) {
            return null;
        }

        return $this->product->requirements->map->section_key
            ->first(fn ($key) => config("screening.sections.{$key}.repeatable"));
    }

    public function log(string $action, ?StaffUser $staff = null, ?string $note = null): SearchActivity
    {
        return $this->activity()->create(['staff_user_id' => $staff?->id, 'action' => $action, 'note' => $note ? mb_substr($note, 0, 500) : null]);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function auditCompanyId(): ?int
    {
        return $this->order?->company_id;
    }
}
