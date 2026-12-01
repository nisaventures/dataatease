<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One entry of an applicant section (an address, employer, school, ...).
 * "data" is the current value; "original_data" keeps what the applicant
 * submitted, so staff corrections never overwrite the original answer.
 */
class ApplicantEntry extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = ['order_id', 'section_key', 'data', 'original_data', 'entered_by_type', 'entered_by_id', 'sort'];

    /** Personal data is encrypted at rest; the audit history records that an entry changed, not its contents. */
    protected array $auditExclude = ['data', 'original_data'];

    protected function casts(): array
    {
        return ['data' => 'encrypted:array', 'original_data' => 'encrypted:array', 'sort' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function enteredBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function value(string $key): mixed
    {
        return $this->data[$key] ?? null;
    }

    public function auditCompanyId(): ?int
    {
        return $this->order?->company_id;
    }
}
