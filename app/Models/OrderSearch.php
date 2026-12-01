<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One product (search) on an order, with the price at the time it was ordered. */
class OrderSearch extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = ['order_id', 'product_id', 'status', 'quantity', 'unit_price', 'assigned_to', 'completed_at', 'completed_by', 'billing_status'];

    protected function casts(): array
    {
        return ['unit_price' => 'decimal:2', 'quantity' => 'integer', 'completed_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function auditCompanyId(): ?int
    {
        return $this->order?->company_id;
    }
}
