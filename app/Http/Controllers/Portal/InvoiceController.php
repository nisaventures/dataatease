<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Ops\Billing\BillingController;
use App\Models\Invoice;
use App\Services\Billing;
use App\Services\Reports;
use App\Support\Audit;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Client invoices (BL-05): issued invoices and credit memos of the signed-in company only. Drafts are never shown. */
class InvoiceController extends Controller
{
    private function find(Request $request, int $id): Invoice
    {
        return Invoice::where('company_id', $request->user('client')->company_id)->issued()->findOrFail($id);
    }

    public function index(Request $request): View
    {
        $company = $request->user('client')->company;
        $invoices = Invoice::where('company_id', $company->id)->issued()->latest('issue_date')->latest('id')->paginate(25);

        return view('portal.invoices.index', [
            'invoices' => $invoices,
            'balance' => app(Billing::class)->ageing($company)->first(),
        ]);
    }

    public function show(Request $request, int $invoice): View
    {
        return view('portal.invoices.show', ['invoice' => $this->find($request, $invoice)->load(['lines', 'payments', 'creditFor', 'creditNotes' => fn ($q) => $q->issued()]), 'profile' => Billing::profile()]);
    }

    public function pdf(Request $request, int $invoice): Response
    {
        $invoice = $this->find($request, $invoice);
        Audit::event('invoice_downloaded', $invoice, [], actor: $request->user('client'));

        return BillingController::download($invoice);
    }

    /** Statement of account: invoices, credit memos and payments for the last 12 months (BL-06). */
    public function statement(Request $request): Response
    {
        $company = $request->user('client')->company;
        $invoices = Invoice::where('company_id', $company->id)->issued()->with('payments')->where('issue_date', '>=', now()->subYear())->orderBy('issue_date')->get();
        Audit::event('statement_downloaded', $company, [], actor: $request->user('client'));

        Reports::roomForPdf();

        return Pdf::loadView('reports.statement', ['company' => $company, 'invoices' => $invoices, 'profile' => Billing::profile(), 'generatedAt' => now(),
            'ageing' => app(Billing::class)->ageing($company)->first()])
            ->setPaper('letter')->setOption(['isRemoteEnabled' => false, 'chroot' => base_path(), 'defaultFont' => 'DejaVu Sans', 'isFontSubsettingEnabled' => true])
            ->download('Statement-'.preg_replace('/[^A-Za-z0-9]+/', '-', $company->name).'-'.now()->format('Y-m-d').'.pdf');
    }
}
