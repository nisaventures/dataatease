<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Findings for a search, or for one applicant entry of a per-entry search
 * (each employer, school, reference, licence). Values are encrypted; the
 * labels at the time of entry are kept so old results still read correctly
 * after a product's result form changes.
 */
class SearchResult extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = ['order_search_id', 'applicant_entry_id', 'data', 'labels', 'record_found', 'state', 'entered_by', 'updated_by', 'finalised_at'];

    /** Findings are sensitive: the audit history records that they changed, not their contents. */
    protected array $auditExclude = ['data', 'labels'];

    protected function casts(): array
    {
        return ['data' => 'encrypted:array', 'labels' => 'encrypted:array', 'record_found' => 'boolean', 'finalised_at' => 'datetime'];
    }

    public function search(): BelongsTo
    {
        return $this->belongsTo(OrderSearch::class, 'order_search_id');
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(ApplicantEntry::class, 'applicant_entry_id')->withTrashed();
    }

    public function isFinal(): bool
    {
        return $this->state === 'final';
    }

    public function auditCompanyId(): ?int
    {
        return $this->search?->order?->company_id;
    }
}
