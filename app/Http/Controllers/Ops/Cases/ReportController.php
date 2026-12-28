<?php

namespace App\Http\Controllers\Ops\Cases;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Services\Reports;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Super Admin report downloads (both versions, RP-03a) and the full-report upload. */
class ReportController extends Controller
{
    public function full(Request $request, string $order, Reports $reports): Response
    {
        return $reports->downloadFull(CaseController::find($order), $request->user('staff'), $request->query('version') === 'uploaded');
    }

    public function progress(Request $request, string $order, Reports $reports): Response
    {
        return $reports->downloadProgress(CaseController::find($order), $request->user('staff'));
    }

    public function search(Request $request, string $order, int $search, Reports $reports): Response
    {
        $item = CaseController::find($order)->searches()->with(['product.resultFields', 'results.entry'])->findOrFail($search);

        return $reports->downloadSearch($item, $request->user('staff'), $request->query('version') === 'uploaded');
    }

    public function authorization(Request $request, string $order, Reports $reports): Response
    {
        return $reports->downloadAuthorization(CaseController::find($order), $request->user('staff'));
    }

    public function upload(Request $request, string $order): RedirectResponse
    {
        $order = CaseController::find($order);
        if ($order->status !== 'completed') {
            return back()->with('warning', 'The full report PDF can be uploaded once the case is completed.');
        }
        $request->validate(['file' => ['required', 'file', 'mimes:pdf', 'max:20480']], ['file.mimes' => 'Upload a PDF file.']);
        $order->reportUploads()->get()->each->delete();
        $doc = Document::store($order, $request->file('file'), 'report_upload', $request->user('staff'));
        Audit::event('report_uploaded', $order, ['type' => 'full', 'document' => $doc->uuid]);

        return back()->with('status', 'Full report PDF uploaded. The client now downloads this file.');
    }

    public function removeUpload(Request $request, string $order): RedirectResponse
    {
        $order = CaseController::find($order);
        // Kept as an earlier version (Data At Ease only) rather than deleted.
        $order->reportUploads()->update(['category' => 'report_version']);
        Audit::event('report_upload_removed', $order, ['type' => 'full']);

        return back()->with('status', 'The client gets the automatic report again. The removed PDF is kept under Files as an earlier version.');
    }
}
