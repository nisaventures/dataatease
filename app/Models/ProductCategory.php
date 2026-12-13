<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\TitleCased;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Throwable;

/**
 * A search category (Verifications, Criminal & civil records, …). Products
 * store the key; the name shown everywhere comes from here, in the order set
 * by Super Admin.
 */
class ProductCategory extends Model
{
    use Auditable, TitleCased;

    /** @var list<string> Stored in Title Case. */
    protected array $titleCased = ['name'];

    private const CACHE = 'product-categories';

    protected $fillable = ['key', 'name', 'sort', 'is_active', 'is_system'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_system' => 'boolean', 'sort' => 'integer'];
    }

    protected static function booted(): void
    {
        $flush = fn () => app()->forgetInstance(self::CACHE);
        static::saved($flush);
        static::deleted($flush);
    }

    /** Every category, in display order (loaded once per request). */
    public static function list(): EloquentCollection
    {
        if (! app()->bound(self::CACHE)) {
            try {
                $list = static::query()->orderBy('sort')->orderBy('name')->get();
            } catch (Throwable) {
                $list = new EloquentCollection; // database not ready
            }
            app()->instance(self::CACHE, $list);
        }

        return app(self::CACHE);
    }

    /** key => name of every category, in display order. */
    public static function labels(): array
    {
        return static::list()->pluck('name', 'key')->all();
    }

    /** key => name of the categories a product can be put in (plus its current one). */
    public static function choices(?string $keep = null): array
    {
        return static::list()->filter(fn (self $c) => $c->is_active || $c->key === $keep)->pluck('name', 'key')->all();
    }

    public static function label(?string $key): string
    {
        return static::labels()[$key] ?? ucfirst((string) $key);
    }

    /** Products grouped by category, groups in the category order. */
    public static function group(Collection $products): Collection
    {
        $order = array_flip(array_keys(static::labels()));

        return $products->groupBy('category')->sortBy(fn ($items, $key) => $order[$key] ?? PHP_INT_MAX);
    }
}
