<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\BusinessDays;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

/** A non-working day excluded from the business-day counter (Part 5). */
class Holiday extends Model
{
    use Auditable;

    protected $fillable = ['date', 'name'];

    protected static function booted(): void
    {
        static::saved(fn () => BusinessDays::flush());
        static::deleted(fn () => BusinessDays::flush());
    }

    /** Stored as a plain Y-m-d string so uniqueness checks and lookups by date work on every database. */
    protected function date(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value ? CarbonImmutable::parse($value)->startOfDay() : null,
            set: fn ($value) => $value ? CarbonImmutable::parse($value)->toDateString() : null,
        );
    }
}
