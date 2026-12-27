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

    protected $fillable = ['product_id', 'key', 'label', 'type', 'options', 'is_required', 'is_record_flag', 'flag_when', 'sort'];

    protected function casts(): array
    {
        return ['options' => 'array', 'is_required' => 'boolean', 'is_record_flag' => 'boolean', 'sort' => 'integer'];
    }

    /** The answer to this yes/no field that needs review: "yes" (a record found) or "no" (nothing found, not verified). */
    public function flagAnswer(): ?string
    {
        return $this->is_record_flag ? ($this->flag_when === 'no' ? 'no' : 'yes') : null;
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
