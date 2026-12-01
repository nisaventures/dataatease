<?php

namespace App\Http\Controllers\Application;

use App\Http\Controllers\Controller;
use App\Models\ApplicantInvitation;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Opens the applicant form from the emailed link. */
class InvitationController extends Controller
{
    public function open(Request $request, string $token): RedirectResponse|View
    {
        $invitation = ApplicantInvitation::findByToken($token);

        if (! $invitation || ! $invitation->isUsable()) {
            $reason = match (true) {
                ! $invitation => 'invalid',
                $invitation->order?->status !== 'invited' => 'submitted',
                $invitation->revoked_at !== null => 'replaced',
                default => 'expired',
            };

            return view('application.unavailable', ['reason' => $reason, 'company' => $invitation?->order?->company?->name]);
        }

        $request->session()->regenerate();
        $request->session()->put(['applicant.order_id' => $invitation->order_id, 'applicant.invitation_id' => $invitation->id]);

        if (! $invitation->opened_at) {
            $invitation->forceFill(['opened_at' => now()])->save();
            Audit::event('invitation_opened', $invitation->order, [], actor: $invitation->order->applicant);
        }

        return redirect()->route('apply.form');
    }

    public function done(Request $request): View|RedirectResponse
    {
        $reference = $request->session()->get('applicant.submitted');

        return $reference ? view('application.done', ['reference' => $reference]) : redirect('/');
    }
}
