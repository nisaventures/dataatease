<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\TitleCased;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A disclosure or authorization text. Its wording lives in immutable
 * versions so each applicant keeps the exact text they saw and signed.
 */
class ConsentDocument extends Model
{
    use Auditable, SoftDeletes, TitleCased;

    /** @var list<string> Stored in Title Case. */
    protected array $titleCased = ['title'];

    protected $fillable = ['key', 'title', 'jurisdiction', 'requires_signature', 'is_active'];

    protected function casts(): array
    {
        return ['requires_signature' => 'boolean', 'is_active' => 'boolean'];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ConsentDocumentVersion::class)->orderByDesc('version');
    }

    public function currentVersion(): HasOne
    {
        return $this->hasOne(ConsentDocumentVersion::class)->latestOfMany('version');
    }

    /** Save new wording as the next version. */
    public function publishVersion(string $body, ?string $note = null, ?StaffUser $by = null): ConsentDocumentVersion
    {
        return $this->versions()->create([
            'version' => (int) $this->versions()->max('version') + 1,
            'body' => $body,
            'change_note' => $note,
            'created_by' => $by?->id,
        ]);
    }
}
