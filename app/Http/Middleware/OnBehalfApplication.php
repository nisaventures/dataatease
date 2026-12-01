<?php

namespace App\Http\Middleware;

use App\Models\Order;
use App\Services\Application\ApplicationContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Client staff filling the form on the applicant's behalf. The order is
 * always looked up within the signed-in user's company.
 */
class OnBehalfApplication
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('client');
        $order = Order::forCompany($user->company_id)->with(['applicant', 'company', 'formVersion'])
            ->where('uuid', (string) $request->route('order'))->firstOrFail();

        if (! $order->isAwaitingForm()) {
            return redirect()->route('portal.orders.show', $order)->with('status', 'The form for this order has already been submitted.');
        }

        $request->attributes->set('application', new ApplicationContext($order, 'client', $user, 'portal.orders.form.', ['order' => $order->uuid]));
        // Controller actions take only the page parameters: drop the order and the area default.
        $request->route()->forgetParameter('order');
        $request->route()->forgetParameter('area');

        return $next($request);
    }
}
