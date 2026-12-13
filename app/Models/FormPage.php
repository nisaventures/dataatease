<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\TitleCased;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One page of a form template draft. */
class FormPage extends Model
{
    use Auditable, TitleCased;

    /** @var list<string> Stored in Title Case. */
    protected array $titleCased = ['title'];

    protected $fillable = [
        'form_template_id', 'key', 'type', 'title', 'body', 'section_key',
        'consent_document_id', 'settings', 'applicant_only', 'is_required', 'sort',
    ];

    protected function casts(): array
    {
        return ['settings' => 'array', 'applicant_only' => 'boolean', 'is_required' => 'boolean', 'sort' => 'integer'];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(FormTemplate::class, 'form_template_id');
    }

    public function consentDocument(): BelongsTo
    {
        return $this->belongsTo(ConsentDocument::class);
    }

    public function typeLabel(): string
    {
        return config("screening.page_types.{$this->type}", $this->type);
    }
}
