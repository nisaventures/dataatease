<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A payment received against an invoice (BL-06). */
class Payment extends Model
{
    use Auditable, SoftDeletes;

    public const METHODS = ['ach' => 'ACH / bank transfer', 'check' => 'Check', 'wire' => 'Wire', 'card' => 'Card', 'other' => 'Other'];

    protected $fillable = ['invoice_id', 'company_id', 'amount', 'paid_on', 'method', 'reference', 'note', 'recorded_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_on' => 'date'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'recorded_by')->withTrashed();
    }

    public function auditCompanyId(): ?int
    {
        return $this->company_id;
    }
}
