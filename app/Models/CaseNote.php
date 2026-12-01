<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Internal staff note on a case. Never visible to clients. */
class CaseNote extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = ['order_id', 'staff_user_id', 'body'];

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'staff_user_id')->withTrashed();
    }

    public function auditCompanyId(): ?int
    {
        return Order::find($this->order_id)?->company_id;
    }
}
