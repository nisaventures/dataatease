<?php

namespace App\Http\Controllers\Ops\Cases;

use App\Http\Controllers\Controller;
use App\Mail\VerificationRequest;
use App\Models\ApplicantEntry;
use App\Models\Order;
use App\Models\VerificationTemplate;
use App\Services\AccountInvitations;
use App\Services\Application\SectionSchema;
use App\Services\Notifier;
use App\Services\VerificationEmail;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;

/**
 * Compose and send a verification email for one applicant entry (employer,
 * school, reference, licence) from a template, filled with the case's
 * information. Sent from Data At Ease's email; replies go to the operations
 * mailbox. The send is logged as a contact attempt and in the audit history
 * (recipient and template only: the text can contain the SSN).
 */
class VerificationEmailController extends Controller
{
    public function compose(Request $request, string $order, int $entry, VerificationEmail $emails): View
    {
        [$case, $item] = $this->load($order, $entry);
        $templates = VerificationTemplate::query()->for($item->section_key)->get();
        abort_if($templates->isEmpty(), 404, 'No verification email templates for this kind of entry yet.');
        $template = $templates->firstWhere('id', $request->integer('template')) ?? $templates->first();
        $draft = $emails->render($template, $case, $item, $request->user('staff'));
        if ($template->usesFullSsn()) {
            Audit::event('national_id_viewed', $case->applicant, ['in' => 'verification email draft']);
        }

        return view('ops.cases.verification-email', [
            'order' => $case, 'entry' => $item, 'schema' => new SectionSchema($item->section_key),
            'templates' => $templates, 'template' => $template, 'draft' => $draft,
            'to' => $item->data['email'] ?? '',
            'replyTo' => VerificationEmail::replyTo($request->user('staff')),
            'mailProblem' => AccountInvitations::deliveryProblem(),
        ]);
    }

    public function send(Request $request, string $order, int $entry): RedirectResponse
    {
        [$case, $item] = $this->load($order, $entry);
        $staff = $request->user('staff');
        $data = $request->validate([
            'template_id' => ['required', 'integer'],
            'to' => ['required', 'email', 'max:255'],
            'cc' => ['nullable', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
        ]);
        $template = VerificationTemplate::find($data['template_id']);

        try {
            Mail::to($data['to'])->cc(array_filter([$data['cc'] ?? null]))
                ->send(new VerificationRequest($data['subject'], $data['body'], VerificationEmail::replyTo($staff), $staff->name));
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->with('warning', 'The email could not be sent: '.mb_substr($e->getMessage(), 0, 200));
        }

        // Contact attempt on the search that verifies this kind of entry.
        $search = $case->searches()->with('product.requirements')->get()->first(fn ($s) => $s->entrySection() === $item->section_key);
        if ($search) {
            $search->attempts()->create(['applicant_entry_id' => $item->id, 'staff_user_id' => $staff->id, 'method' => 'email', 'contact' => $data['to'],
                'outcome' => 'sent', 'note' => 'Verification email: '.($template?->name ?? 'custom'), 'attempted_at' => now()]);
        }
        app(Notifier::class)->teamUpdate('case_email_sent', $case, $staff,
            'sent a verification email'.($search ? ' for the '.$search->product->name.' search' : ''));
        Audit::event('verification_email_sent', $case, ['to' => $data['to'], 'cc' => $data['cc'] ?? null, 'template' => $template?->name, 'entry' => $item->id]);

        return redirect()->route('ops.cases.show', [$case, 'tab' => 'applicant'])->with('status', "Verification email sent to {$data['to']}.".($search ? ' It is logged as a contact attempt on '.$search->product->name.'.' : ''));
    }

    /** @return array{0: Order, 1: ApplicantEntry} */
    private function load(string $order, int $entry): array
    {
        $case = CaseController::find($order);
        $item = $case->entries()->whereIn('section_key', array_keys(VerificationTemplate::SECTIONS))->findOrFail($entry);

        return [$case, $item];
    }
}
