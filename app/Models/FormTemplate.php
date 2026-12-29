<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\TitleCased;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * An applicant form for a country (optionally a state or a single client).
 * Pages are edited as a draft; publishing freezes them into a version.
 * Applications always stay on the version they started with.
 */
class FormTemplate extends Model
{
    use Auditable, SoftDeletes, TitleCased;

    /** @var list<string> Stored in Title Case. */
    protected array $titleCased = ['name'];

    protected $fillable = ['name', 'country_code', 'state', 'company_id', 'is_default', 'is_active'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    public function pages(): HasMany
    {
        return $this->hasMany(FormPage::class)->orderBy('sort');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(FormTemplateVersion::class)->orderByDesc('version');
    }

    public function latestVersion(): HasOne
    {
        return $this->hasOne(FormTemplateVersion::class)->latestOfMany('version');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'country_code', 'code');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function locationLabel(): string
    {
        return collect([
            $this->country?->name ?? $this->country_code,
            $this->state,
            $this->company?->name,
        ])->filter()->implode(' · ');
    }

    /** Re-number pages 10, 20, 30… after a move. */
    public function renumberPages(): void
    {
        $this->pages()->get()->values()->each(fn (FormPage $page, int $i) => $page->sort !== ($i + 1) * 10
            ? $page->update(['sort' => ($i + 1) * 10])
            : null);
    }

    /** Whether the draft differs from the latest published version. */
    public function hasUnpublishedChanges(): bool
    {
        $latest = $this->versions()->first();
        if (! $latest) {
            return true;
        }

        // Compare page settings and the consent version each page points at.
        $normalise = fn (array $pages) => collect($pages)->map(function (array $page) {
            $page['consent'] = $page['consent']['version_id'] ?? null;
            ksort($page);

            return $page;
        })->all();

        return $normalise($latest->pages) != $normalise($this->snapshotPages());
    }

    /**
     * Snapshot of the draft pages. With consent text, the snapshot also
     * freezes the current wording (and version number) of each consent.
     */
    public function snapshotPages(bool $withConsentText = true): array
    {
        return $this->pages()->with('consentDocument.currentVersion')->get()->map(function (FormPage $page) use ($withConsentText) {
            $data = $page->only(['key', 'type', 'title', 'body', 'section_key', 'settings', 'applicant_only', 'is_required', 'sort']);
            $data['consent_document_id'] = $page->consent_document_id;

            if ($withConsentText && $page->consentDocument) {
                $current = $page->consentDocument->currentVersion;
                $data['consent'] = [
                    'key' => $page->consentDocument->key,
                    'title' => $page->consentDocument->title,
                    'version_id' => $current?->id,
                    'version' => $current?->version,
                    'body' => $current?->body,
                ];
            }

            return $data;
        })->all();
    }

    /**
     * Consent wording published in the Operations Console reaches the form (round 25): when a
     * consent used by the latest published version has a newer version, a new form version is
     * published with only the consent texts refreshed (draft page edits are left unpublished).
     * Returns the latest version.
     */
    public function publishConsentUpdates(): ?FormTemplateVersion
    {
        $latest = $this->versions()->first();
        if (! $latest) {
            return null;
        }
        $docs = ConsentDocument::with('currentVersion')->whereIn('id', collect($latest->pages)->pluck('consent_document_id')->filter())->get()->keyBy('id');
        $changed = false;
        $pages = collect($latest->pages)->map(function (array $page) use ($docs, &$changed) {
            $doc = $docs[$page['consent_document_id'] ?? 0] ?? null;
            $current = $doc?->currentVersion;
            if ($current && isset($page['consent']) && ($page['consent']['version_id'] ?? null) !== $current->id) {
                $page['consent'] = ['key' => $doc->key, 'title' => $doc->title, 'version_id' => $current->id, 'version' => $current->version, 'body' => $current->body];
                $changed = true;
            }

            return $page;
        })->all();
        if (! $changed) {
            return $latest;
        }

        return DB::transaction(function () use ($pages) {
            $next = (int) $this->versions()->lockForUpdate()->max('version') + 1;
            $version = $this->versions()->create([
                'version' => $next, 'pages' => $pages, 'published_at' => now(),
                'change_note' => 'Consent wording updated (published automatically when the consent text changed).',
            ]);
            Audit::event('form_consents_updated', $this, ['version' => $next]);

            return $version;
        });
    }

    public function auditCompanyId(): ?int
    {
        return $this->company_id;
    }
}
