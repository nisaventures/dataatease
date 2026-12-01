<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Applicant information section a product needs (e.g. 2 references, 7 years of addresses). */
class ProductRequirement extends Model
{
    use Auditable;

    protected $fillable = ['product_id', 'section_key', 'min_entries', 'max_entries', 'years_history'];

    protected function casts(): array
    {
        return ['min_entries' => 'integer', 'max_entries' => 'integer', 'years_history' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function sectionLabel(): string
    {
        return config("screening.sections.{$this->section_key}.label", $this->section_key);
    }
}
