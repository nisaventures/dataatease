<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\TitleCased;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One field of the findings form Data At Ease staff complete for a product. */
class ProductResultField extends Model
{
    use Auditable, TitleCased;

    /** @var list<string> Stored in Title Case. */
    protected array $titleCased = ['label'];

    protected $fillable = ['product_id', 'key', 'label', 'type', 'options', 'is_required', 'is_record_flag', 'sort'];

    protected function casts(): array
    {
        return ['options' => 'array', 'is_required' => 'boolean', 'is_record_flag' => 'boolean', 'sort' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
