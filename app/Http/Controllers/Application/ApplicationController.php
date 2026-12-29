<?php

namespace App\Http\Controllers\Application;

use App\Http\Controllers\Controller;
use App\Models\ApplicantEntry;
use App\Models\Country;
use App\Models\Document;
use App\Services\Application\ApplicationContext;
use App\Services\Application\ApplicationForm;
use App\Services\Application\FormPage;
use App\Services\Notifier;
use App\Services\Reports;
use App\Support\Audit;
use App\Support\DrawnSignature;
use App\Support\Text;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The applicant form, page by page. The same screens serve the applicant
 * (emailed link) and client staff filling in on the applicant's behalf; the
 * ApplicationContext set by middleware says which. Every page is saved as
 * soon as it is completed, so the form can be left and resumed.
 */
class ApplicationController extends Controller
{
    private function form(Request $request): ApplicationForm
    {
        /** @var ApplicationContext $context */
        $context = $request->attributes->get('application');
        $context->order->useCurrentConsentWording();

        return new ApplicationForm($context);
    }

    private function pageOrFail(ApplicationForm $form, string $key): FormPage
    {
        return $form->page($key) ?? abort(404);
    }

    public function show(Request $request, ?string $page = null): View|RedirectResponse
    {
        $form = $this->form($request);
        $ctx = $form->context;

        if ($page === null) {
            return redirect($ctx->route('page', ['page' => $form->firstIncomplete()->key]));
        }

        $current = $this->pageOrFail($form, $page);
        if (! $form->isReachable($current)) {
            return redirect($ctx->route('page', ['page' => $form->firstIncomplete()->key]))
                ->with('status', 'Please complete this page first.');
        }

        $order = $ctx->order->load(['company', 'applicant']);
        $data = [
            'form' => $form,
            'ctx' => $ctx,
            'page' => $current,
            'order' => $order,
            'countries' => Country::forSelect()->get(),
        ];

        if ($current->type === 'section') {
            if ($current->section === 'identity') {
                // Round 25: the details typed when the order was placed are not shown. The person
                // filling the form enters their own; once they have saved this page, their answers show.
                $ownAnswers = $form->isComplete($current);
                $data['values'] = $ownAnswers ? $order->applicant->only(array_keys($current->schema()->fields())) : [];
                $data['values']['national_id'] = null; // never echoed back
                $data['storedId'] = $ownAnswers ? $order->applicant->maskedNationalId() : null;
            } elseif ($current->isRepeatable()) {
                $data['entries'] = $form->entries($current->section);
                $editing = $request->query('entry');
                if ($editing === 'new' || ($editing && $data['entries']->contains('id', (int) $editing))) {
                    $data['editing'] = $editing === 'new' ? null : $data['entries']->firstWhere('id', (int) $editing);
                    $data['values'] = $data['editing']?->data ?? [];
                    $data['entryMode'] = true;
                }
            } else {
                $data['values'] = $form->entries($current->section)->first()?->data ?? [];
            }
        }

        if (in_array($current->type, ['consent', 'signature'], true)) {
            $data['signed'] = $order->consents()->where('page_key', $current->key)->first();
            $data['showCopyRequest'] = $this->offersCopyRequest($form, $current);
            $data['copyStates'] = Text::stateList($current->settings['copy_request_states'] ?? []);
            $data['copyDefault'] = (bool) $request->session()->get('release_copy_requested.'.$order->id, false);
        }

        if (in_array($current->type, ['documents', 'release'], true)) {
            $data['documents'] = $order->documents()->whereIn('category', $current->type === 'release' ? ['signed_release'] : ['applicant_id', 'supporting'])->latest('id')->get();
        }

        if ($current->type === 'review') {
            $data['entriesBySection'] = $order->entries()->get()->groupBy('section_key');
            $data['allDocuments'] = $order->documents()->latest('id')->get();
            $data['ready'] = $form->isReadyToSubmit();
        }

        return view('application.page', $data);
    }

    public function save(Request $request, string $page): RedirectResponse
    {
        $form = $this->form($request);
        $current = $this->pageOrFail($form, $page);
        abort_unless($form->isReachable($current), 403);
        $ctx = $form->context;
        $order = $ctx->order;

        match ($current->type) {
            'content' => null,
            'consent', 'signature' => $this->saveConsent($request, $form, $current),
            'section' => $this->saveSection($request, $form, $current),
            'documents' => $this->checkDocuments($form, $current),
            'release' => $this->checkRelease($request, $form),
            default => abort(404),
        };

        $form->markComplete($current);
        Audit::event('form_page_completed', $order, ['page' => $current->key, 'by' => $ctx->role]);

        $next = $form->next($current);

        return redirect($ctx->route('page', ['page' => $next?->key ?? $current->key]));
    }

    // ------------------------------------------------------------------ consents and signature

    /**
     * The state notice tells applicants to tick a box to ask for a free copy of
     * their report, so the box is always there on that page (whatever state the
     * applicant lives in); the label names the states the right comes from.
     */
    private function offersCopyRequest(ApplicationForm $form, FormPage $page): bool
    {
        return ! empty($page->settings['copy_request_states']);
    }

    private function saveConsent(Request $request, ApplicationForm $form, FormPage $page): void
    {
        $order = $form->order();
        if ($order->consents()->where('page_key', $page->key)->exists()) {
            return; // already accepted; consents are immutable
        }
        abort_unless($page->consent && $page->consent['version_id'], 500, 'This form version has no consent text.');

        $rules = ['acknowledge' => ['accepted']];
        $messages = ['acknowledge.accepted' => 'Please confirm that you have read this.'];
        if ($page->type === 'signature') {
            $rules['typed_name'] = ['required', 'string', 'max:255'];
            $messages['acknowledge.accepted'] = 'Please confirm that your typed name and signature are your electronic signature.';
        }
        $data = $request->validate($rules, $messages);

        $drawn = null;
        if ($page->type === 'signature') {
            $problems = [];
            $expected = $this->normaliseName($order->applicant->first_name.' '.$order->applicant->last_name);
            $typed = $this->normaliseName($data['typed_name']);
            $full = $this->normaliseName($order->applicant->fullName());
            if ($typed !== $expected && $typed !== $full) {
                $problems['typed_name'] = 'Type your full name exactly as entered on the personal details page: '.$order->applicant->first_name.' '.$order->applicant->last_name.'.';
            }
            if ($form->context->isApplicant()) {
                // The applicant also signs by hand in the signature box.
                [$drawn, $problem] = DrawnSignature::decode($request->input('drawn_signature'));
                if ($problem) {
                    $problems['drawn_signature'] = $problem;
                }
            }
            if ($problems) {
                throw ValidationException::withMessages($problems);
            }
        }

        $signature = $drawn !== null ? DrawnSignature::store($order, $drawn, $form->context->author()) : null;

        $consent = $order->consents()->create([
            'page_key' => $page->key,
            'consent_document_version_id' => $page->consent['version_id'],
            'text_sha256' => hash('sha256', $form->text($page->consent['body'])),
            'typed_name' => $data['typed_name'] ?? null,
            'copy_requested' => $this->offersCopyRequest($form, $page) && $request->boolean('copy_requested'),
            'signature_document_id' => $signature?->id,
            'on_behalf_by_type' => $form->context->isApplicant() ? null : $form->context->actor?->getMorphClass(),
            'on_behalf_by_id' => $form->context->isApplicant() ? null : $form->context->actor?->getKey(),
            'signed_at' => now(),
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ]);
        Audit::event($page->type === 'signature' ? 'consent_signed' : 'consent_accepted', $order, ['page' => $page->key, 'consent_version' => $page->consent['version'] ?? null, 'consent_id' => $consent->id]);
    }

    private function normaliseName(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/', ' ', trim($name)));
    }

    // ------------------------------------------------------------------ sections

    private function saveSection(Request $request, ApplicationForm $form, FormPage $page): void
    {
        $order = $form->order();
        $schema = $page->schema();

        if ($page->isRepeatable()) {
            $count = $form->entries($page->section)->count();
            if ($count < max($page->minEntries, $page->required ? 1 : 0)) {
                $need = max($page->minEntries, 1);
                throw ValidationException::withMessages(['entries' => "Please add at least {$need} ".str('entry')->plural($need).' before continuing.']);
            }

            return;
        }

        if ($page->section === 'identity') {
            $applicant = $order->applicant;
            // "Leave it empty to keep it" only once this page has been saved by the person filling the form.
            $clean = $schema->validate($request->all(), ['national_id' => $form->isComplete($page) ? $applicant->national_id : null]);
            $applicant->fill($clean)->save();

            return;
        }

        $clean = $schema->validate($request->all());
        $entry = $form->entries($page->section)->first();
        $entry ? $entry->update(['data' => $clean]) : $order->entries()->create([
            'section_key' => $page->section,
            'data' => $clean,
            'entered_by_type' => $form->context->author()->getMorphClass(),
            'entered_by_id' => $form->context->author()->getKey(),
        ]);
    }

    public function storeEntry(Request $request, string $page): RedirectResponse
    {
        $form = $this->form($request);
        $current = $this->pageOrFail($form, $page);
        abort_unless($current->isRepeatable() && $form->isReachable($current), 404);

        $existing = $form->entries($current->section);
        if ($current->maxEntries && $existing->count() >= $current->maxEntries) {
            return redirect($form->context->route('page', ['page' => $current->key]))->with('status', "You can add up to {$current->maxEntries}.");
        }

        $clean = $current->schema()->validate($request->all());
        $form->order()->entries()->create([
            'section_key' => $current->section,
            'data' => $clean,
            'entered_by_type' => $form->context->author()->getMorphClass(),
            'entered_by_id' => $form->context->author()->getKey(),
            'sort' => (int) $existing->max('sort') + 1,
        ]);

        return redirect($form->context->route('page', ['page' => $current->key]))->with('status', 'Saved.');
    }

    public function updateEntry(Request $request, string $page, int $entry): RedirectResponse
    {
        $form = $this->form($request);
        $current = $this->pageOrFail($form, $page);
        $model = $this->entryOrFail($form, $current, $entry);

        $model->update(['data' => $current->schema()->validate($request->all())]);

        return redirect($form->context->route('page', ['page' => $current->key]))->with('status', 'Saved.');
    }

    public function destroyEntry(Request $request, string $page, int $entry): RedirectResponse
    {
        $form = $this->form($request);
        $current = $this->pageOrFail($form, $page);
        $this->entryOrFail($form, $current, $entry)->delete();

        if ($form->entries($current->section)->count() < max($current->minEntries, 1)) {
            $form->markIncomplete($current);
        }

        return redirect($form->context->route('page', ['page' => $current->key]))->with('status', 'Removed.');
    }

    private function entryOrFail(ApplicationForm $form, FormPage $page, int $id): ApplicantEntry
    {
        abort_unless($page->isRepeatable() && $form->isReachable($page), 404);

        return $form->order()->entries()->where('section_key', $page->section)->findOrFail($id);
    }

    // ------------------------------------------------------------------ documents

    public function storeDocument(Request $request, string $page): RedirectResponse|JsonResponse
    {
        $form = $this->form($request);
        $current = $this->pageOrFail($form, $page);
        abort_unless(in_array($current->type, ['documents', 'release'], true) && $form->isReachable($current), 404);

        $categories = $current->type === 'release' ? ['signed_release'] : ['applicant_id', 'supporting'];
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.config('screening.upload_max_kb'), 'mimes:'.implode(',', config('screening.upload_mimes'))],
            'category' => ['required', 'in:'.implode(',', $categories)],
        ], ['file.mimes' => 'Upload a photo (JPG, PNG, HEIC, WEBP) or a PDF.', 'file.max' => 'The file is too large (10 MB maximum).']);

        if ($form->order()->documents()->count() >= 20) {
            return back()->withErrors(['file' => 'You have reached the limit of 20 files.']);
        }

        $document = Document::store($form->order(), $request->file('file'), $data['category'], $form->context->author());
        Audit::event('document_uploaded', $form->order(), ['document' => $document->uuid, 'category' => $document->category]);

        $next = $form->context->route('page', ['page' => $current->key]);
        if ($request->expectsJson()) { // sent by the page (glass.js), which retries once if the connection drops
            session()->flash('status', 'File uploaded.');

            return response()->json(['redirect' => $next]);
        }

        return redirect($next)->with('status', 'File uploaded.');
    }

    public function destroyDocument(Request $request, string $page, string $document): RedirectResponse
    {
        $form = $this->form($request);
        $current = $this->pageOrFail($form, $page);
        abort_unless(in_array($current->type, ['documents', 'release'], true) && $form->isReachable($current), 404);

        $doc = $form->order()->documents()->where('uuid', $document)->firstOrFail();
        $doc->delete();

        if ($current->type === 'release' && ! $form->order()->documents()->where('category', 'signed_release')->exists()) {
            $form->markIncomplete($current);
        }

        return redirect($form->context->route('page', ['page' => $current->key]))->with('status', 'File removed.');
    }

    private function checkDocuments(ApplicationForm $form, FormPage $page): void
    {
        if (($page->settings['required'] ?? false) && ! $form->order()->documents()->where('category', 'applicant_id')->exists()) {
            throw ValidationException::withMessages(['file' => 'Please upload a photo ID before continuing.']);
        }
    }

    private function checkRelease(Request $request, ApplicationForm $form): void
    {
        if (! $form->order()->documents()->where('category', 'signed_release')->exists()) {
            throw ValidationException::withMessages(['file' => 'Upload the authorization signed by the applicant before continuing.']);
        }
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Please confirm the applicant signed this authorization.']);
    }

    /**
     * The applicant signs the authorization on this screen (with the client or
     * staff member who is completing the form for them). The signature is
     * merged into a PDF of the authorization, which is kept as the signed
     * release, in place of a printed and scanned copy.
     */
    public function signRelease(Request $request, string $page, Reports $reports): RedirectResponse
    {
        $form = $this->form($request);
        $current = $this->pageOrFail($form, $page);
        abort_unless($current->type === 'release' && $form->isReachable($current) && ! $form->context->isApplicant(), 404);
        $order = $form->order();

        $data = $request->validate([
            'typed_name' => ['required', 'string', 'max:255'],
            'witness_confirm' => ['accepted'],
        ], [
            'typed_name.required' => 'Ask the applicant to type their full name.',
            'witness_confirm.accepted' => 'Please tick the box to confirm that you have read the disclosure and authorize the Employment Screening.',
        ]);

        $problems = [];
        $typed = $this->normaliseName($data['typed_name']);
        if (! in_array($typed, [$this->normaliseName($order->applicant->first_name.' '.$order->applicant->last_name), $this->normaliseName($order->applicant->fullName())], true)) {
            $problems['typed_name'] = 'The name must match the applicant: '.$order->applicant->first_name.' '.$order->applicant->last_name.'.';
        }
        [$png, $problem] = DrawnSignature::decode($request->input('drawn_signature'));
        if ($problem) {
            $problems['drawn_signature'] = str_replace('Please sign', 'Ask the applicant to sign', $problem);
        }
        if ($problems) {
            throw ValidationException::withMessages($problems);
        }

        // The free-copy choice is made on the signed form; carry it to the state notices page.
        $copyRequested = $request->boolean('copy_requested') && $order->authorizationPages()->contains(fn ($a) => ! empty($a['settings']['copy_request_states']));
        $request->session()->put('release_copy_requested.'.$order->id, $copyRequested);

        $actor = $form->context->actor;
        $signature = DrawnSignature::store($order, $png, $form->context->author());
        $witness = $form->context->role === 'staff'
            ? ($actor?->name ?? 'a staff member').' of Data At Ease'
            : ($actor?->name ?? 'a user').' of '.$order->company->name;

        $pdf = $reports->signedReleasePdf($order, [
            'typedName' => trim(preg_replace('/\s+/', ' ', $data['typed_name'])),
            'signature' => 'data:image/png;base64,'.base64_encode($png),
            'signedAt' => now(),
            'witness' => $witness,
            'ip' => $request->ip(),
            'copyRequested' => $copyRequested,
        ]);
        $doc = Document::storeContents($order, $pdf, 'Signed authorization - '.$order->applicant->fullName().'.pdf', 'application/pdf', 'signed_release', $form->context->author());

        Audit::event('release_signed_on_screen', $order, ['document' => $doc->uuid, 'signature' => $signature->uuid ?? null, 'by' => $form->context->role]);
        $form->markComplete($current);
        Audit::event('form_page_completed', $order, ['page' => $current->key, 'by' => $form->context->role]);

        $next = $form->next($current);

        return redirect($form->context->route('page', ['page' => $next?->key ?? $current->key]))
            ->with('status', 'Signed authorization created and saved to the order.');
    }

    // ------------------------------------------------------------------ submit

    public function submit(Request $request): RedirectResponse
    {
        $form = $this->form($request);
        $ctx = $form->context;
        $order = $ctx->order;

        if (! $form->isReadyToSubmit()) {
            return redirect($ctx->route('page', ['page' => $form->firstIncomplete()->key]))->with('status', 'Some pages still need to be completed.');
        }
        $request->validate(['attest' => ['accepted']], ['attest.accepted' => 'Please confirm the information is true and complete.']);

        DB::transaction(function () use ($order, $ctx) {
            // Keep the answers exactly as submitted; later corrections by staff change "data" only.
            $order->entries()->get()->each(fn (ApplicantEntry $e) => $e->forceFill(['original_data' => $e->data])->saveQuietly());
            $order->forceFill(['submitted_at' => now(), 'requested_at' => now(), 'fill_mode' => $ctx->role])->save();
            $order->transitionTo('requested', $ctx->isApplicant() ? 'Submitted by the applicant' : 'Submitted on the applicant\'s behalf', $ctx->author());
            $order->invitations()->whereNull('revoked_at')->update(['revoked_at' => now()]);
            Audit::event('form_submitted', $order, ['by' => $ctx->role]);
        });
        app(Notifier::class)->formSubmitted($order->fresh());

        if ($ctx->isApplicant()) {
            $request->session()->forget(['applicant.order_id', 'applicant.invitation_id']);
            $request->session()->put('applicant.submitted', $order->reference);

            return redirect()->route('apply.done');
        }

        return redirect()->route($ctx->role === 'staff' ? 'ops.cases.show' : 'portal.orders.show', $order)->with('status', 'The form was submitted. The order is now Requested.');
    }
}
