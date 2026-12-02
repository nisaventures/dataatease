<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** One line of an invoice: a search, a package, a third-party fee, an adjustment or a credit. Locked once issued. */
class InvoiceLine extends Model
{
    use Auditable;

    protected $fillable = ['invoice_id', 'order_id', 'order_search_id', 'kind', 'description', 'quantity', 'unit_price', 'amount', 'is_rebill', 'sort'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'unit_price' => 'decimal:2', 'amount' => 'decimal:2', 'is_rebill' => 'boolean'];
    }

    protected static function booted(): void
    {
        $guard = function (InvoiceLine $line) {
            if (($line->invoice ?? Invoice::find($line->invoice_id))?->isDraft() === false) {
                throw new LogicException('Lines of an issued invoice cannot change.');
            }
        };
        static::updating($guard);
        static::deleting($guard);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withTrashed();
    }

    public function search(): BelongsTo
    {
        return $this->belongsTo(OrderSearch::class, 'order_search_id')->withTrashed();
    }

    public function auditCompanyId(): ?int
    {
        return Invoice::find($this->invoice_id)?->company_id;
    }
}
