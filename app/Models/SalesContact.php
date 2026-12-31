<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One outreach entry for a sales lead: who was contacted, how, and when (created_at). */
class SalesContact extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = ['sales_lead_id', 'person_name', 'email', 'phone', 'link', 'note', 'staff_user_id'];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(SalesLead::class, 'sales_lead_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'staff_user_id')->withTrashed();
    }

    /** Short label for the link: the site and path without "https://www." (e.g. linkedin.com/in/jane). */
    public function linkLabel(): ?string
    {
        if (! $this->link) {
            return null;
        }
        $label = preg_replace('#^https?://(www\.)?#i', '', $this->link);

        return rtrim(mb_strimwidth((string) $label, 0, 48, '…'), '/');
    }
}
