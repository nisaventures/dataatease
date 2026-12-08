<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A message on an order. Clients see staff messages as "Data At Ease" only:
 * staff names are never shown in the Client Portal.
 */
class OrderMessage extends Model
{
    use Auditable;

    protected $fillable = ['order_id', 'author_type', 'author_id', 'body', 'read_by_client_at', 'read_by_staff_at'];

    protected function casts(): array
    {
        return ['read_by_client_at' => 'datetime', 'read_by_staff_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function author(): MorphTo
    {
        return $this->morphTo();
    }

    public function isFromStaff(): bool
    {
        return $this->author_type === 'staff_user';
    }

    /** Name shown to clients. */
    public function clientFacingAuthor(): string
    {
        return $this->isFromStaff() ? 'Data At Ease' : ($this->author?->name ?? 'Your team');
    }

    public function auditCompanyId(): ?int
    {
        return $this->order?->company_id;
    }
}
