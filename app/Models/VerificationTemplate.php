<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\TitleCased;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * An email template: a verification request (employer, school, reference,
 * licence board) or an email to the candidate, sent from the case's Email
 * Candidate tab.
 */
class VerificationTemplate extends Model
{
    use Auditable, TitleCased;

    /** @var list<string> Stored in Title Case. */
    protected array $titleCased = ['name'];

    /** Kinds of applicant entry a template can be used for. */
    public const SECTIONS = ['employment' => 'Employment', 'education' => 'Education', 'reference' => 'Professional Reference', 'licence' => 'Professional License'];

    /** Templates written to the candidate (the applicant). */
    public const CANDIDATE = 'candidate';

    /** Every choice for "Used For". */
    public static function uses(): array
    {
        return [self::CANDIDATE => 'Email to the Candidate'] + array_map(fn ($l) => $l.' Verification', self::SECTIONS);
    }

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
