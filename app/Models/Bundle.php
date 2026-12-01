<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A named set of products configured for one client (legacy "pro_pack"). */
class Bundle extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = ['company_id', 'name', 'description', 'bundle_price', 'is_active'];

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

    public function auditCompanyId(): ?int
    {
        return $this->company_id;
    }
}
