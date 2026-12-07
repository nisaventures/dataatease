<?php

namespace App\Http\Controllers\Ops\Catalogue;

use App\Http\Controllers\Controller;
use App\Models\VerificationTemplate;
use App\Services\VerificationEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Verification email templates (employers, schools, references, licence boards). */
class VerificationTemplateController extends Controller
{
    public function index(): View
    {
        return view('ops.verification-templates.index', [
            'templates' => VerificationTemplate::orderByRaw('section is null')->orderBy('section')->orderBy('sort')->orderBy('name')->get(),
            'placeholders' => VerificationEmail::placeholders(null),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        VerificationTemplate::create($this->validated($request, 'newTemplate') + ['created_by' => $request->user('staff')->id]);

        return to_route('ops.verification-templates.index')->with('status', 'Template added. It appears on matching entries in each case\'s Applicant tab.');
    }

    public function update(Request $request, int $template): RedirectResponse
    {
        VerificationTemplate::findOrFail($template)->update($this->validated($request, 'template'.$template));

        return to_route('ops.verification-templates.index')->with('status', 'Template saved.');
    }

    public function destroy(int $template): RedirectResponse
    {
        VerificationTemplate::findOrFail($template)->delete();

        return to_route('ops.verification-templates.index')->with('status', 'Template deleted.');
    }

    private function validated(Request $request, string $bag): array
    {
        $data = $request->validateWithBag($bag, [
            'name' => ['required', 'string', 'max:120'],
            'section' => ['nullable', Rule::in(array_keys(VerificationTemplate::SECTIONS))],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:10000'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        return ['name' => $data['name'], 'section' => $data['section'] ?? null, 'subject' => $data['subject'], 'body' => $data['body'],
            'sort' => $data['sort'] ?? 0, 'is_active' => $request->boolean('is_active', true)];
    }
}
