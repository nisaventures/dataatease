<?php

namespace App\Http\Middleware;

use App\Models\Order;
use App\Services\Application\ApplicationContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Data At Ease staff completing the applicant form in an emergency (signed release required, like clients). */
class StaffApplication
{
    public function handle(Request $request, Closure $next): Response
    {
        $order = Order::with(['applicant', 'company', 'formVersion'])->where('uuid', (string) $request->route('order'))->firstOrFail();

        if (! $order->isAwaitingForm()) {
            return redirect()->route('ops.cases.show', $order)->with('status', 'The form for this case has already been submitted.');
        }

        $request->attributes->set('application', new ApplicationContext($order, 'staff', $request->user('staff'), 'ops.cases.form.', ['order' => $order->uuid]));
        $request->route()->forgetParameter('order');
        $request->route()->forgetParameter('area');

        return $next($request);
    }
}
