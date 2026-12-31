<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Internal staff note on a case. Never visible to clients. Its author can edit it (the earlier text stays in the audit history); notes are never deleted. */
class CaseNote extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = ['order_id', 'staff_user_id', 'body', 'edited_at'];

    protected function casts(): array
    {
        return ['edited_at' => 'datetime'];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'staff_user_id')->withTrashed();
    }

    public function auditCompanyId(): ?int
    {
        return Order::find($this->order_id)?->company_id;
    }
}
