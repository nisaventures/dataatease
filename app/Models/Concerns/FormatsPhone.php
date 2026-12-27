<?php

namespace App\Models\Concerns;

use App\Support\Phone;
use Illuminate\Database\Eloquent\Casts\Attribute;

/** Stores and shows the phone attribute as +CC-123-456-1234 or 123-456-1234. */
trait FormatsPhone
{
    protected function phone(): Attribute
    {
        return Attribute::make(get: fn (?string $v) => Phone::format($v), set: fn (?string $v) => Phone::format($v));
    }
}
