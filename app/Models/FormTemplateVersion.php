<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Immutable, published snapshot of a form template. */
class FormTemplateVersion extends Model
{
    use Auditable;

    public $timestamps = false;

    protected $fillable = ['form_template_id', 'version', 'pages', 'change_note', 'published_by', 'published_at'];

    protected function casts(): array
    {
        return ['pages' => 'array', 'version' => 'integer', 'published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Published form versions are immutable.'));
        static::deleting(fn () => throw new LogicException('Published form versions are immutable.'));
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(FormTemplate::class, 'form_template_id');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'published_by');
    }
}
