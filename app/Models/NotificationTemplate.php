<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Custom wording for a notification email, for everyone or for one client (OP-24). */
class NotificationTemplate extends Model
{
    use Auditable;

    protected $fillable = ['event', 'company_id', 'subject', 'body', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function auditCompanyId(): ?int
    {
        return $this->company_id;
    }
}
