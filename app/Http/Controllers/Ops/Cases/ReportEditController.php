<?php

namespace App\Http\Controllers\Ops\Cases;

use App\Http\Controllers\Controller;
use App\Services\ReportCorrection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Edit a completed report: corrections replace the PDF the client downloads (earlier version kept). */
class ReportEditController extends Controller
{
    public function edit(string $order): View|RedirectResponse
    {
        $order = CaseController::find($order);
        if ($order->status !== 'completed') {
            return to_route('ops.cases.show', $order)->with('warning', 'Only a completed report can be edited.');
        }
        $order->load(['applicant', 'searches.product.resultFields', 'searches.results.entry', 'reportUploads']);

        return view('ops.cases.report-edit', ['order' => $order]);
    }

    public function update(Request $request, string $order, ReportCorrection $correction): RedirectResponse
    {
        $order = CaseController::find($order);
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], ['reason.required' => 'Say what was corrected, for example: “Typo in the last name.”'])['reason'];

        $changed = $correction->correct($order, (array) $request->input('applicant', []), (array) $request->input('results', []), $request->user('staff'), $reason);

        return to_route('ops.cases.show', [$order, 'tab' => 'documents'])->with('status', $changed
            ? 'Report updated. The client now downloads the corrected PDF; the earlier version is kept under Files.'
            : 'Nothing was changed.');
    }
}
