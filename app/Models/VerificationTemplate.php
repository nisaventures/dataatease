<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\TitleCased;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A ready-made verification email (employer, school, reference, licence board). */
class VerificationTemplate extends Model
{
    use Auditable, TitleCased;

    /** @var list<string> Stored in Title Case. */
    protected array $titleCased = ['name'];

    /** Kinds of applicant entry a template can be used for. */
    public const SECTIONS = ['employment' => 'Employment', 'education' => 'Education', 'reference' => 'Professional reference', 'licence' => 'Professional license'];

    protected $fillable = ['name', 'section', 'subject', 'body', 'is_active', 'sort', 'created_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** Active templates for an entry of this kind (its own and the ones for any kind). */
    public function scopeFor(Builder $query, string $section): Builder
    {
        return $query->where('is_active', true)->where(fn ($q) => $q->whereNull('section')->orWhere('section', $section))
            ->orderByRaw('section is null')->orderBy('sort')->orderBy('name');
    }

    public function usesFullSsn(): bool
    {
        return str_contains($this->subject.' '.$this->body, '{ssn}');
    }
}
