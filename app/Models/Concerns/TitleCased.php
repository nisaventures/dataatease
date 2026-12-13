<?php

namespace App\Models\Concerns;

use App\Support\Text;

/**
 * Names and labels listed in $titleCased are stored in house Title Case
 * ("Social Security Number Verification"), whoever types them.
 */
trait TitleCased
{
    public function setAttribute($key, $value)
    {
        if (is_string($value) && in_array($key, $this->titleCased ?? [], true)) {
            $value = Text::title($value);
        }

        return parent::setAttribute($key, $value);
    }
}
