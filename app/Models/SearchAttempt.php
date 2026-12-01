<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One contact attempt while verifying an entry (employer, school, reference, licence board). */
class SearchAttempt extends Model
{
    use Auditable;

    public const METHODS = ['phone' => 'Phone', 'email' => 'Email', 'fax' => 'Fax', 'web' => 'Website / online portal', 'mail' => 'Mail', 'other' => 'Other'];

    public const OUTCOMES = ['reached' => 'Reached / verified', 'left_message' => 'Left message', 'no_answer' => 'No answer', 'sent' => 'Request sent',
        'wrong_number' => 'Wrong contact details', 'refused' => 'Refused to verify', 'other' => 'Other'];

    protected $fillable = ['order_search_id', 'applicant_entry_id', 'staff_user_id', 'method', 'contact', 'outcome', 'note', 'attempted_at'];

    protected function casts(): array
    {
        return ['attempted_at' => 'datetime'];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'staff_user_id')->withTrashed();
    }

    public function auditCompanyId(): ?int
    {
        return OrderSearch::find($this->order_search_id)?->order?->company_id;
    }
}
