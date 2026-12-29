<?php

namespace App\Http\Controllers\Ops\Cases;

use App\Http\Controllers\Controller;
use App\Models\DocumentRequest;
use App\Models\Order;
use App\Notifications\DocumentRequestEmail;
use App\Services\Notifier;
use App\Services\VerificationEmail;
use App\Support\Audit;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Throwable;

/** Email Candidate tab > Request Documents: email the candidate a secure upload link (round 24). */
class DocumentRequestController extends Controller
{
    /** Default subject and text for the request (staff can change both before sending). */
    public static function draft(Order $order): array
    {
        return [
            'subject' => 'Action Required: '.$order->company->name.': Documents for Your Employment Screening',
            'body' => 'Dear '.$order->applicant->first_name.",\n\n"
                .'Data At Ease needs a few more documents to complete your Employment Screening for '.Text::sentenceEnd($order->company->name)."\n\n"
                ."Please use the secure button below to upload them. You can add photos or PDFs, and a short note if you wish.\n\n"
                .'If you have questions, please contact our support team at assistance@dataatease.com.',
        ];
    }

    public function store(Request $request, string $order): RedirectResponse
    {
        $case = CaseController::find($order);
        $staff = $request->user('staff');
        $data = $request->validate([
            'request_to' => ['required', 'email', 'max:255'],
            'request_cc' => ['nullable', 'email', 'max:255'],
            'request_subject' => ['required', 'string', 'max:255'],
            'request_body' => ['required', 'string', 'max:10000'],
        ], [
            'request_to.required' => 'Enter the email address to send the link to.',
            'request_to.email' => 'Enter a valid email address.',
        ]);
        $back = fn () => redirect()->route('ops.cases.show', [$case, 'tab' => 'email'])->withFragment('request-documents');

        [$docRequest, $token] = DocumentRequest::issue($case, $data['request_to'], $staff);
        $mail = new DocumentRequestEmail($data['request_subject'], $data['request_body'], route('upload.show', $token),
            $docRequest->expires_at->appDate(), VerificationEmail::replyTo($staff));
        try {
            Notification::route('mail', array_filter([$data['request_to'] => $case->applicant->fullName()]))->notify($mail);
            if (! empty($data['request_cc'])) {
                Notification::route('mail', $data['request_cc'])->notify($mail);
            }
        } catch (Throwable $e) {
            report($e);
            $docRequest->delete();

            return $back()->withInput()->with('warning', 'The email could not be sent: '.mb_substr($e->getMessage(), 0, 200));
        }

        Audit::event('document_request_sent', $case, ['to' => $data['request_to'], 'cc' => $data['request_cc'] ?? null, 'valid_until' => $docRequest->expires_at->toDateString()]);
        app(Notifier::class)->teamUpdate('case_email_sent', $case, $staff, 'sent the applicant a secure link to upload documents');

        return $back()->with('status', "Secure upload link sent to {$data['request_to']}. Files the candidate sends will appear under Documents & Report.");
    }
}
