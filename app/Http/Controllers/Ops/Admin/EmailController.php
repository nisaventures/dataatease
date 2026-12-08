<?php

namespace App\Http\Controllers\Ops\Admin;

use App\Http\Controllers\Controller;
use App\Services\AccountInvitations;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;

/** Shows how outgoing email is configured (never the password) and sends a test email. */
class EmailController extends Controller
{
    public function index(): View
    {
        $mailer = config('mail.default');

        return view('ops.email.index', [
            'mailer' => $mailer,
            'smtp' => config('mail.mailers.smtp'),
            'from' => config('mail.from'),
            'problem' => AccountInvitations::deliveryProblem(),
        ]);
    }

    public function test(Request $request): RedirectResponse
    {
        $to = $request->user('staff')->email;

        if ($problem = AccountInvitations::deliveryProblem()) {
            return back()->with('warning', 'No test email was sent. '.$problem);
        }

        try {
            Mail::raw('This is a test email from Data At Ease ('.config('app.url').").\n\nIf you can read this, invitations and notifications will be delivered.", function ($message) use ($to) {
                $message->to($to)->subject('Data At Ease test email');
            });
        } catch (Throwable $e) {
            report($e);

            return back()->with('warning', 'The test email could not be sent: '.mb_substr($e->getMessage(), 0, 300));
        }

        Audit::event('test_email_sent', null, ['to' => $to]);

        return back()->with('status', "Test email sent to {$to}. Check the inbox and the spam folder.");
    }
}
