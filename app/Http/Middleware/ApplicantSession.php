<?php

namespace App\Http\Middleware;

use App\Models\ApplicantInvitation;
use App\Models\Order;
use App\Services\Application\ApplicationContext;
use App\Support\Audit;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The applicant's form session, opened from a valid invitation link. */
class ApplicantSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $order = Order::with(['applicant', 'company', 'formVersion'])->find($request->session()->get('applicant.order_id'));
        $invitation = ApplicantInvitation::find($request->session()->get('applicant.invitation_id'));

        if (! $order || ! $invitation || $invitation->order_id !== $order->id || ! $invitation->isUsable()) {
            $request->session()->forget(['applicant.order_id', 'applicant.invitation_id']);

            return response()->view('application.unavailable', ['reason' => 'session', 'company' => $order?->company?->name], 403);
        }

        Audit::setDefaultActor($order->applicant);
        $request->attributes->set('application', new ApplicationContext($order, 'applicant', null, 'apply.'));

        try {
            return $next($request);
        } finally {
            Audit::setDefaultActor(null); // never leak the applicant into another request
        }
    }
}
