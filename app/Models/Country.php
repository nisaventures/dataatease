<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Country extends Model
{
    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['code', 'name', 'phone_prefix', 'sort_priority', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_priority' => 'integer'];
    }

    /** Active countries for drop-downs, United States first (requirement AX-13). */
    public function scopeForSelect(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_priority')->orderBy('name');
    }
}
