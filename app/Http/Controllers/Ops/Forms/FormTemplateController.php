<?php

namespace App\Http\Controllers\Ops\Forms;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\ConsentDocument;
use App\Models\Country;
use App\Models\FormTemplate;
use App\Models\FormTemplateVersion;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Applicant form templates per country, optionally per state or client.
 * Pages are edited as a draft; publishing freezes them (with the consent
 * wording of the moment) into an immutable version.
 */
class FormTemplateController extends Controller
{
    public function index(): View
    {
        return view('ops.forms.index', [
            'templates' => FormTemplate::with(['country', 'company', 'latestVersion'])->withCount('pages')
                ->orderBy('country_code')->orderByDesc('is_default')->orderBy('state')->orderBy('name')->get(),
            'countries' => Country::forSelect()->get(),
            'companies' => Company::where('status', 'active')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $source = $request->filled('copy_from') ? FormTemplate::findOrFail($request->integer('copy_from')) : null;

        $template = DB::transaction(function () use ($data, $source) {
            $template = FormTemplate::create($data + ['is_active' => true]);
            $this->applyDefault($template);

            foreach ($source?->pages ?? [] as $page) {
                $template->pages()->create($page->only($page->getFillable()) + ['form_template_id' => $template->id]);
            }

            return $template;
        });

        return to_route('ops.forms.edit', $template)->with('status', $source
            ? "Draft created from “{$source->name}”. Adjust the pages, then publish."
            : 'Draft created. Add pages, then publish.');
    }

    public function edit(FormTemplate $form): View
    {
        $form->load(['pages.consentDocument', 'versions.publisher', 'country', 'company']);

        return view('ops.forms.edit', [
            'template' => $form,
            'countries' => Country::forSelect()->get(),
            'companies' => Company::where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'consents' => ConsentDocument::where('is_active', true)->orderBy('title')->get(),
            'unpublished' => $form->hasUnpublishedChanges(),
        ]);
    }

    public function update(Request $request, FormTemplate $form): RedirectResponse
    {
        $form->update($this->validated($request, $form) + ['is_active' => $request->boolean('is_active')]);
        $this->applyDefault($form);

        return to_route('ops.forms.edit', $form)->with('status', 'Form settings saved.');
    }

    public function publish(Request $request, FormTemplate $form): RedirectResponse
    {
        $note = $request->validate(['change_note' => ['required', 'string', 'min:5', 'max:500']])['change_note'];

        if ($form->pages()->count() === 0) {
            return back()->withErrors(['change_note' => 'Add at least one page before publishing.']);
        }
        if (! $form->hasUnpublishedChanges()) {
            return back()->withErrors(['change_note' => 'Nothing has changed since the last published version.']);
        }

        $version = Audit::withReason($note, fn () => DB::transaction(fn () => $form->versions()->create([
            'version' => (int) $form->versions()->lockForUpdate()->max('version') + 1,
            'pages' => $form->snapshotPages(),
            'change_note' => $note,
            'published_by' => $request->user('staff')->id,
            'published_at' => now(),
        ])));

        return to_route('ops.forms.edit', $form)->with('status', "Version {$version->version} published. New applications use it; applications already started keep their version.");
    }

    public function version(FormTemplate $form, FormTemplateVersion $version): View
    {
        return view('ops.forms.version', ['template' => $form, 'version' => $version->load('publisher')]);
    }

    private function validated(Request $request, ?FormTemplate $template = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'country_code' => ['required', 'size:2', Rule::exists('countries', 'code')],
            'state' => ['nullable', 'string', 'max:60'],
            'company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')],
            'is_default' => ['boolean'],
        ]);
        $data['is_default'] = $request->boolean('is_default') && empty($data['state']) && empty($data['company_id']);
        $data['state'] = $data['state'] ? mb_strtoupper(trim($data['state'])) : null;

        return $data;
    }

    /** Only one default form per country. */
    private function applyDefault(FormTemplate $template): void
    {
        if ($template->is_default) {
            FormTemplate::where('country_code', $template->country_code)->where('id', '!=', $template->id)
                ->where('is_default', true)->get()->each->update(['is_default' => false]);
        }
    }
}
