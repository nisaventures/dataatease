<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Immutable wording of a consent document at a point in time. */
class ConsentDocumentVersion extends Model
{
    use Auditable;

    public const UPDATED_AT = null;

    protected $fillable = ['consent_document_id', 'version', 'body', 'change_note', 'created_by'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Consent versions are immutable. Publish a new version instead.'));
        static::deleting(fn () => throw new LogicException('Consent versions are immutable.'));
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(ConsentDocument::class, 'consent_document_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'created_by');
    }
}
