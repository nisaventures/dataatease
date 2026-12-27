<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Reports;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Client report downloads: always scoped to the signed-in company (RP-06, CP-08). */
class ReportController extends Controller
{
    private function order(Request $request, string $uuid): Order
    {
        return Order::forCompany($request->user('client')->company_id)->where('uuid', $uuid)->with(['company', 'applicant'])->firstOrFail();
    }

    public function full(Request $request, string $order, Reports $reports): Response
    {
        return $reports->downloadFull($this->order($request, $order), $request->user('client'));
    }

    public function progress(Request $request, string $order, Reports $reports): Response
    {
        return $reports->downloadProgress($this->order($request, $order), $request->user('client'));
    }

    public function search(Request $request, string $order, int $search, Reports $reports): Response
    {
        $item = $this->order($request, $order)->searches()->with(['product.resultFields', 'results.entry', 'order.company', 'order.applicant'])->findOrFail($search);

        return $reports->downloadSearch($item, $request->user('client'));
    }

    public function authorization(Request $request, string $order, Reports $reports): Response
    {
        return $reports->downloadAuthorization($this->order($request, $order), $request->user('client'));
    }
}
