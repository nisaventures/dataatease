<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\TitleCased;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A screening product (search). Configured entirely from the Operations
 * Console: which applicant information it needs, the result form staff
 * complete, the consents it requires and its price. Products are retired,
 * never deleted, so past orders keep displaying correctly.
 */
class Product extends Model
{
    use Auditable, SoftDeletes, TitleCased;

    /** @var list<string> Stored in Title Case. */
    protected array $titleCased = ['name'];

    protected $fillable = [
        'code', 'name', 'category', 'description', 'status', 'per_entry',
        'turnaround_days', 'source_url', 'standard_price', 'currency', 'sort', 'result_layout',
    ];

    /** Result form layouts: standard grid, or one question per row (reference questionnaires). */
    public const RESULT_LAYOUTS = ['standard' => 'Standard (Fields Side by Side)', 'questions' => 'Questionnaire (One Question per Row)'];

    protected function casts(): array
    {
        return [
            'per_entry' => 'boolean',
            'standard_price' => 'decimal:2',
            'turnaround_days' => 'integer',
            'sort' => 'integer',
        ];
    }

    public function requirements(): HasMany
    {
        return $this->hasMany(ProductRequirement::class);
    }

    public function resultFields(): HasMany
    {
        return $this->hasMany(ProductResultField::class)->orderBy('sort');
    }

    /** Alias used by scoped route binding ({product}/fields/{field}). */
    public function fields(): HasMany
    {
        return $this->resultFields();
    }

    public function consents(): BelongsToMany
    {
        return $this->belongsToMany(ConsentDocument::class);
    }

    public function clientPrices(): HasMany
    {
        return $this->hasMany(ClientPrice::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort')->orderBy('name');
    }

    public function categoryLabel(): string
    {
        return ProductCategory::label($this->category);
    }

    /** Price for a client: their custom price if set, otherwise the standard price. */
    public function priceFor(?Company $company): ?string
    {
        if ($company) {
            $custom = $this->clientPrices->firstWhere('company_id', $company->id)
                ?? $this->clientPrices()->where('company_id', $company->id)->first();

            if ($custom) {
                return $custom->unit_price;
            }
        }

        return $this->standard_price;
    }

    /**
     * True when "Yes" on the record flag field is the good answer, as in a
     * verification (the school or employer was found and confirmed) where "No"
     * needs review. In a criminal or other record search "Yes" (a record found)
     * needs review. Set per search on its Result Form.
     */
    public function foundIsGood(): bool
    {
        return $this->resultFields->firstWhere('is_record_flag', true)?->flagAnswer() === 'no';
    }

    public function needsApplicantInformation(): bool
    {
        return $this->requirements->isNotEmpty();
    }
}
