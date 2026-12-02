<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Which new record came from which legacy row. */
class LegacyImportMap extends Model
{
    public $timestamps = false;

    protected $table = 'legacy_import_map';

    protected $fillable = ['legacy_import_id', 'legacy_table', 'legacy_key', 'model_type', 'model_id'];
}
