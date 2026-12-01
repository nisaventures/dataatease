<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Which form pages are complete, and who completed them. */
class FormProgress extends Model
{
    public $timestamps = false;

    protected $table = 'form_progress';

    protected $fillable = ['order_id', 'page_key', 'completed_by_type', 'completed_by_id', 'completed_by_role', 'completed_at', 'ip_address'];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }

    public function completedBy(): MorphTo
    {
        return $this->morphTo();
    }
}
