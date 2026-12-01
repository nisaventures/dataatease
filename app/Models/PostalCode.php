<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Built-in ZIP → city/state reference (GeoNames, CC BY 4.0). */
class PostalCode extends Model
{
    public $timestamps = false;

    protected $fillable = ['country_code', 'postal_code', 'place', 'state_code', 'state_name'];
}
