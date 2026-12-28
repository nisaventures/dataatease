<?php

namespace App\Http\Controllers\Ops\Cases;

use App\Http\Controllers\Controller;
use App\Services\ReportCorrection;
use App\Services\Reports;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Edit a completed report as a page: any text can be changed, and saving makes
 * the edited report the PDF the client downloads (earlier version kept).
 */
class ReportEditController extends Controller
{
    public function edit(Request $request, string $order, Reports $reports): View|RedirectResponse
    {
        $order = CaseController::find($order);
        if ($order->status !== 'completed') {
            return to_route('ops.cases.show', $order)->with('warning', 'Only a completed report can be edited.');
        }
        $order->load(['applicant', 'reportUploads']);
        $fromCase = $request->boolean('from_case');

        return view('ops.cases.report-edit', [
            'order' => $order,
            'fromCase' => $fromCase,
            'edited' => $reports->editedSource($order) !== null,
            'frameUrl' => route('ops.cases.report.page', [$order, 'from_case' => $fromCase ? 1 : null]),
        ]);
    }

    /** The report itself, shown inside the editor. It runs no scripts; the editor page makes it editable. */
    public function page(Request $request, string $order, Reports $reports): Response
    {
        $order = CaseController::find($order);
        abort_unless($order->status === 'completed', 404);

        return response($reports->editorHtml($order, $request->boolean('from_case')))->withHeaders([
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:; frame-ancestors 'self'; base-uri 'none'; form-action 'none'",
            'X-Frame-Options' => 'SAMEORIGIN',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function update(Request $request, string $order, ReportCorrection $correction): RedirectResponse
    {
        $order = CaseController::find($order);
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'regions' => ['required', 'array'],
            'regions.*' => ['nullable', 'string'],
        ], ['reason.required' => 'Say what was changed, for example: “Corrected the summary wording.”', 'regions.required' => 'The report could not be read. Reload the page and try again.']);

        $changed = $request->boolean('changed') && $correction->saveEdited($order, $data['regions'], $request->user('staff'), $data['reason']);

        return to_route('ops.cases.show', [$order, 'tab' => 'documents'])->with('status', $changed
            ? 'Report saved. The client now downloads the edited PDF; the earlier version is kept under Files.'
            : 'Nothing was changed.');
    }
}
