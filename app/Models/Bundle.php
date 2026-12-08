<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A cluster: a named set of searches for one client, ordered with one click
 * (legacy "pro_pack"). Created by Data At Ease staff or by the client's
 * administrators in the Client Portal. Only staff can give it a fixed price.
 */
class Bundle extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = ['company_id', 'name', 'description', 'bundle_price', 'is_active', 'created_by_type', 'created_by_id'];

    protected function casts(): array
    {
        return ['bundle_price' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class)->orderBy('sort')->orderBy('name');
    }

    public function createdBy(): MorphTo
    {
        return $this->morphTo();
    }

    /** Created by the client in the Client Portal (rather than by Data At Ease). */
    public function isClientMade(): bool
    {
        return $this->created_by_type === 'client_user';
    }

    public function auditCompanyId(): ?int
    {
        return $this->company_id;
    }
}
