<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\TitleCased;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Standard wording for findings (Section 13 "Result templates"), for one search type or all. */
class ResultTemplate extends Model
{
    use Auditable, TitleCased;

    /** @var list<string> Stored in Title Case. */
    protected array $titleCased = ['title'];

    protected $fillable = ['product_id', 'title', 'body', 'is_active', 'sort', 'created_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** Active wording offered when entering findings for this search type. */
    public function scopeFor(Builder $query, int $productId): Builder
    {
        return $query->where('is_active', true)->where(fn ($q) => $q->whereNull('product_id')->orWhere('product_id', $productId))
            ->orderByRaw('product_id is null')->orderBy('sort')->orderBy('title');
    }
}
