<?php

namespace App\Http\Controllers\Ops\Forms;

use App\Http\Controllers\Controller;
use App\Models\ConsentDocument;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Consent and disclosure texts. Wording is never edited in place: each
 * change is published as a new version, so every applicant keeps the
 * exact text they saw and signed.
 */
class ConsentController extends Controller
{
    public function index(): View
    {
        return view('ops.consents.index', [
            'documents' => ConsentDocument::with('currentVersion')->withCount(['versions'])->orderByDesc('is_active')->orderBy('title')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'jurisdiction' => ['required', 'string', 'max:40', 'regex:/^[A-Z]{2}(-[A-Z0-9]{1,3})?$/'],
            'requires_signature' => ['boolean'],
            'body' => ['required', 'string', 'max:20000'],
        ], ['jurisdiction.regex' => 'Use a country code such as US, or country and state such as US-CA.']);

        $key = Str::limit(Str::slug($data['title'], '_'), 70, '');
        for ($base = $key, $i = 2; ConsentDocument::withTrashed()->where('key', $key)->exists(); $i++) {
            $key = "{$base}_{$i}";
        }

        $document = ConsentDocument::create([
            'key' => $key,
            'title' => $data['title'],
            'jurisdiction' => $data['jurisdiction'],
            'requires_signature' => $request->boolean('requires_signature'),
            'is_active' => true,
        ]);
        $document->publishVersion($data['body'], 'First version', $request->user('staff'));

        return to_route('ops.consents.edit', $document)->with('status', "“{$document->title}” created.");
    }

    public function edit(ConsentDocument $consent): View
    {
        return view('ops.consents.edit', [
            'document' => $consent->load(['versions.author', 'currentVersion']),
        ]);
    }

    public function update(Request $request, ConsentDocument $consent): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'jurisdiction' => ['required', 'string', 'max:40', 'regex:/^[A-Z]{2}(-[A-Z0-9]{1,3})?$/'],
            'requires_signature' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        $consent->update($data + ['requires_signature' => $request->boolean('requires_signature'), 'is_active' => $request->boolean('is_active')]);

        return to_route('ops.consents.edit', $consent)->with('status', 'Details saved.');
    }

    public function publish(Request $request, ConsentDocument $consent): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:20000'],
            'change_note' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        if (trim($data['body']) === trim((string) $consent->currentVersion?->body)) {
            return back()->withErrors(['body' => 'The wording is unchanged.'])->withInput();
        }

        $version = Audit::withReason($data['change_note'], fn () => $consent->publishVersion($data['body'], $data['change_note'], $request->user('staff')));

        return to_route('ops.consents.edit', $consent)->with('status', "Version {$version->version} published. Publish the forms that use it so new applicants see it.");
    }
}
