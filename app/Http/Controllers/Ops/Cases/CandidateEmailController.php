<?php

namespace App\Http\Controllers\Ops\Cases;

use App\Http\Controllers\Controller;
use App\Mail\VerificationRequest;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\StaffUser;
use App\Models\VerificationTemplate;
use App\Services\Notifier;
use App\Services\VerificationEmail;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * The case's Email Candidate tab: pick an email template, change the text as
 * needed and send it to the candidate (or any address). Sent from Data At
 * Ease's email; replies go to the operations mailbox. Each send is in the
 * case history (recipient, subject and template only: the text can contain
 * the SSN).
 */
class CandidateEmailController extends Controller
{
    /** Data for the tab: templates in use (candidate ones first), the chosen one filled in, and earlier sends. */
    public static function tabData(Request $request, Order $order, VerificationEmail $emails): array
    {
        $staff = $request->user('staff');
        $templates = VerificationTemplate::where('is_active', true)
            ->orderByRaw('case when section = ? then 0 when section is null then 1 else 2 end', [VerificationTemplate::CANDIDATE])
            ->orderBy('sort')->orderBy('name')->get();
        $template = $templates->firstWhere('id', $request->integer('template')) ?? $templates->first();
        $draft = $template ? $emails->render($template, $order, null, $staff) : ['subject' => '', 'body' => ''];
        if ($template?->usesFullSsn() && $request->query('tab') === 'email') {
            Audit::event('national_id_viewed', $order->applicant, ['in' => 'candidate email draft']);
        }

        return [
            'emailTemplates' => $templates, 'emailTemplate' => $template, 'emailDraft' => $draft,
            'emailReplyTo' => VerificationEmail::replyTo($staff),
            'emailsSent' => AuditLog::where('order_id', $order->id)->whereIn('event', ['candidate_email_sent', 'document_request_sent'])->latest('id')->get(),
            'requestDraft' => DocumentRequestController::draft($order),
        ];
    }

    public function send(Request $request, string $order): RedirectResponse
    {
        $case = CaseController::find($order);
        /** @var StaffUser $staff */
        $staff = $request->user('staff');
        $data = $request->validate([
            'template_id' => ['nullable', 'integer'],
            'to' => ['required', 'email', 'max:255'],
            'cc' => ['nullable', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
        ], [
            'to.required' => 'Enter the email address to send to.',
            'to.email' => 'Enter a valid email address to send to.',
            'cc.email' => 'Enter a valid email address for the copy.',
        ]);
        $template = VerificationTemplate::find($data['template_id'] ?? 0);
        $back = fn () => redirect()->route('ops.cases.show', [$case, 'tab' => 'email', 'template' => $template?->id]);

        if (preg_match('/\{[a-z0-9_]+\}/', $data['subject'].' '.$data['body'], $m)) {
            return $back()->withInput()->withErrors(['body' => "Replace the placeholder {$m[0]} with the right information before sending."]);
        }

        try {
            Mail::to($data['to'])->cc(array_filter([$data['cc'] ?? null]))
                ->send(new VerificationRequest($data['subject'], $data['body'], VerificationEmail::replyTo($staff), $staff->name,
                    'This email was sent by Data At Ease, a consumer reporting agency, about your Employment Screening. Please reply to this email with any questions.'));
        } catch (Throwable $e) {
            report($e);

            return $back()->withInput()->with('warning', 'The email could not be sent: '.mb_substr($e->getMessage(), 0, 200));
        }

        app(Notifier::class)->teamUpdate('case_email_sent', $case, $staff,
            'emailed the applicant: “'.Str::limit($data['subject'], 70).'”');
        Audit::event('candidate_email_sent', $case, ['to' => $data['to'], 'cc' => $data['cc'] ?? null, 'subject' => $data['subject'], 'template' => $template?->name]);

        return $back()->with('status', "Email sent to {$data['to']}.");
    }
}
