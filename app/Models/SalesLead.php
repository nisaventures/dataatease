<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A company Data At Ease has reached out to (Sales, Operations Console only). */
class SalesLead extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = ['company_name', 'notes', 'created_by', 'last_contact_at'];

    protected function casts(): array
    {
        return ['last_contact_at' => 'datetime'];
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(SalesContact::class)->latest('created_at')->latest('id');
    }

    public function latestContact(): HasOne
    {
        return $this->hasOne(SalesContact::class)->latestOfMany();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'created_by')->withTrashed();
    }

    /** Keep the "last entry" time in step with the entries. */
    public function touchLastContact(): void
    {
        $this->forceFill(['last_contact_at' => $this->contacts()->max('created_at')])->saveQuietly();
    }
}
