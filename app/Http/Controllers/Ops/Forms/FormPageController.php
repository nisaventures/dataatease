<?php

namespace App\Http\Controllers\Ops\Forms;

use App\Http\Controllers\Controller;
use App\Models\FormPage;
use App\Models\FormTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Pages of a form template draft. */
class FormPageController extends Controller
{
    public function store(Request $request, FormTemplate $form): RedirectResponse
    {
        $data = $this->validated($request);
        $key = Str::limit(Str::slug($data['title'], '_'), 50, '') ?: 'page';
        for ($base = $key, $i = 2; $form->pages()->where('key', $key)->exists(); $i++) {
            $key = "{$base}_{$i}";
        }

        // New pages go before "Review and submit" when there is one.
        $review = $form->pages()->where('type', 'review')->first();
        $sort = $review && $data['type'] !== 'review' ? $review->sort - 1 : (int) $form->pages()->max('sort') + 10;

        $form->pages()->create($data + ['key' => $key, 'sort' => $sort]);
        $form->renumberPages();

        return $this->back($form, "Page “{$data['title']}” added to the draft.");
    }

    public function update(Request $request, FormTemplate $form, FormPage $page): RedirectResponse
    {
        $page->update($this->validated($request));

        return $this->back($form, "Page “{$page->title}” saved in the draft.");
    }

    public function move(Request $request, FormTemplate $form, FormPage $page): RedirectResponse
    {
        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];
        $pages = $form->pages()->get()->values();
        $index = $pages->search(fn ($p) => $p->is($page));
        $target = $direction === 'up' ? $index - 1 : $index + 1;

        if ($pages->has($target)) {
            $ordered = $pages->all();
            [$ordered[$index], $ordered[$target]] = [$ordered[$target], $ordered[$index]];
            foreach (array_values($ordered) as $i => $p) {
                if ($p->sort !== ($i + 1) * 10) {
                    $p->update(['sort' => ($i + 1) * 10]);
                }
            }
        }

        return $this->back($form);
    }

    public function destroy(FormTemplate $form, FormPage $page): RedirectResponse
    {
        $page->delete();
        $form->renumberPages();

        return $this->back($form, "Page “{$page->title}” removed from the draft.");
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(config('screening.page_types')))],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:10000'],
            'section_key' => ['nullable', 'required_if:type,section', Rule::in(array_keys(config('screening.sections')))],
            'consent_document_id' => ['nullable', 'required_if:type,consent,signature', Rule::exists('consent_documents', 'id')],
            'applicant_only' => ['boolean'],
            'is_required' => ['boolean'],
            'show_for_states' => ['nullable', 'string', 'max:200'],
        ], [
            'section_key.required_if' => 'Choose which applicant section this page collects.',
            'consent_document_id.required_if' => 'Choose the consent text for this page.',
        ]);

        $states = collect(preg_split('/[\s,]+/', (string) ($data['show_for_states'] ?? '')))->filter()->map(fn ($s) => mb_strtoupper($s))->values()->all();

        return [
            'type' => $data['type'],
            'title' => $data['title'],
            'body' => $data['body'] ?? null,
            'section_key' => $data['type'] === 'section' ? $data['section_key'] : null,
            'consent_document_id' => in_array($data['type'], ['consent', 'signature'], true) ? $data['consent_document_id'] : null,
            'applicant_only' => $request->boolean('applicant_only'),
            'is_required' => $request->boolean('is_required'),
            'settings' => $states ? ['show_for_states' => $states] : null,
        ];
    }

    private function back(FormTemplate $form, ?string $message = null): RedirectResponse
    {
        return to_route('ops.forms.edit', $form)->with('status', $message);
    }
}
