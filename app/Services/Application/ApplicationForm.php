<?php

namespace App\Services\Application;

use App\Models\ApplicantEntry;
use App\Models\Order;
use App\Support\Text;
use Illuminate\Support\Collection;

/**
 * Builds the applicant form for one order from its frozen template version
 * and the searches ordered:
 *  - "Sections required by ordered products" expands into one page per section,
 *    with the strictest entry rules of all products needing it;
 *  - pages limited to certain states appear only for applicants living there;
 *  - when someone fills on the applicant's behalf, applicant-only pages
 *    (e-signature) are replaced by a mandatory signed-release upload.
 */
class ApplicationForm
{
    /** Sections always collected on their own pages, never via "product sections". */
    private const ALWAYS = ['identity', 'address', 'documents'];

    private ?Collection $pages = null;

    public function __construct(public readonly ApplicationContext $context) {}

    public function order(): Order
    {
        return $this->context->order;
    }

    /** @return Collection<int, FormPage> */
    public function pages(): Collection
    {
        if ($this->pages) {
            return $this->pages;
        }

        $requirements = $this->requirements();
        $state = $this->applicantState();
        $pages = collect();
        $releaseAdded = false;

        foreach ($this->order()->formVersion->pages as $raw) {
            $settings = $raw['settings'] ?? [];

            if (! empty($settings['show_for_states']) && $state && ! in_array($state, $settings['show_for_states'], true)) {
                continue;
            }

            if (($raw['applicant_only'] ?? false) && ! $this->context->isApplicant() && $raw['type'] !== 'review') {
                if (! $releaseAdded) {
                    $pages->push(new FormPage('signed_release', 'release', 'Signed authorization'));
                    $releaseAdded = true;
                }

                continue;
            }

            if ($raw['type'] === 'product_sections') {
                foreach ($requirements as $section => $rule) {
                    if (in_array($section, self::ALWAYS, true)) {
                        continue;
                    }
                    $pages->push(new FormPage(
                        key: "section_{$section}",
                        type: 'section',
                        title: config("screening.sections.{$section}.label"),
                        body: config("screening.sections.{$section}.description"),
                        section: $section,
                        minEntries: $rule['min'],
                        maxEntries: $rule['max'],
                        yearsHistory: $rule['years'],
                    ));
                }

                continue;
            }

            $rule = $requirements[$raw['section_key'] ?? ''] ?? null;
            $pages->push(new FormPage(
                key: $raw['key'],
                type: $raw['type'],
                title: $raw['title'],
                body: $raw['body'] ?? null,
                section: $raw['type'] === 'section' ? $raw['section_key'] : null,
                consent: $raw['consent'] ?? null,
                required: (bool) ($raw['is_required'] ?? true),
                settings: $settings,
                minEntries: $rule['min'] ?? (($raw['type'] === 'section' && ($raw['is_required'] ?? true)) ? 1 : 0),
                maxEntries: $rule['max'] ?? null,
                yearsHistory: $rule['years'] ?? null,
            ));
        }

        // Filling on behalf always needs the signed release, even if no page was applicant-only.
        if (! $this->context->isApplicant() && ! $releaseAdded) {
            $reviewIndex = $pages->search(fn (FormPage $p) => $p->type === 'review');
            $pages->splice($reviewIndex === false ? $pages->count() : $reviewIndex, 0, [new FormPage('signed_release', 'release', 'Signed authorization')]);
        }

        return $this->pages = $pages->values();
    }

    public function page(string $key): ?FormPage
    {
        return $this->pages()->first(fn (FormPage $p) => $p->key === $key);
    }

    public function position(FormPage $page): int
    {
        return $this->pages()->search(fn (FormPage $p) => $p->key === $page->key) + 1;
    }

    public function previous(FormPage $page): ?FormPage
    {
        return $this->pages()->get($this->position($page) - 2);
    }

    public function next(FormPage $page): ?FormPage
    {
        return $this->pages()->get($this->position($page));
    }

    /** @return array<int, string> */
    public function completedKeys(): array
    {
        return $this->order()->progress()->pluck('page_key')->all();
    }

    public function isComplete(FormPage $page): bool
    {
        return in_array($page->key, $this->completedKeys(), true);
    }

    public function firstIncomplete(): FormPage
    {
        $done = $this->completedKeys();

        return $this->pages()->first(fn (FormPage $p) => ! in_array($p->key, $done, true)) ?? $this->pages()->last();
    }

    /** A page can be opened once every page before it is complete (no skipping ahead). */
    public function isReachable(FormPage $page): bool
    {
        return $this->position($page) <= $this->position($this->firstIncomplete());
    }

    /** Everything except the review page itself is complete. */
    public function isReadyToSubmit(): bool
    {
        $done = $this->completedKeys();

        return $this->pages()->every(fn (FormPage $p) => $p->type === 'review' || in_array($p->key, $done, true));
    }

    public function markComplete(FormPage $page): void
    {
        $author = $this->context->author();
        $this->order()->progress()->updateOrCreate(['page_key' => $page->key], [
            'completed_by_type' => $author->getMorphClass(),
            'completed_by_id' => $author->getKey(),
            'completed_by_role' => $this->context->role,
            'completed_at' => now(),
            'ip_address' => request()->ip(),
        ]);
    }

    public function markIncomplete(FormPage $page): void
    {
        $this->order()->progress()->where('page_key', $page->key)->delete();
    }

    /** @return Collection<int, ApplicantEntry> */
    public function entries(string $section): Collection
    {
        return $this->order()->entries()->where('section_key', $section)->get();
    }

    /** US state (or region) of the current address, used for state-specific pages. */
    public function applicantState(): ?string
    {
        $address = $this->order()->entries()->where('section_key', 'address')->first();

        return $address ? ($address->data['state'] ?? null) : null;
    }

    /** Replace {company} and {applicant} placeholders in texts shown to the applicant. */
    public function text(?string $text): string
    {
        return Text::fill($text, ['{company}' => $this->order()->company->name, '{applicant}' => $this->order()->applicant->fullName()]);
    }

    /**
     * Strictest rule per section across the ordered products.
     *
     * @return array<string, array{min: int, max: ?int, years: ?int}>
     */
    public function requirements(): array
    {
        $rules = [];
        $searches = $this->order()->searches()->with('product.requirements')->get();

        foreach ($searches as $search) {
            foreach ($search->product->requirements as $req) {
                $current = $rules[$req->section_key] ?? ['min' => 0, 'max' => null, 'years' => null];
                $rules[$req->section_key] = [
                    'min' => max($current['min'], $req->min_entries),
                    'max' => $current['max'] === null ? $req->max_entries : ($req->max_entries === null ? $current['max'] : min($current['max'], $req->max_entries)),
                    'years' => max((int) $current['years'], (int) $req->years_history) ?: null,
                ];
            }
        }

        // Keep the order sections are listed in config.
        return collect(config('screening.sections'))->keys()->filter(fn ($k) => isset($rules[$k]))
            ->mapWithKeys(fn ($k) => [$k => $rules[$k]])->all();
    }
}
