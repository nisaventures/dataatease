<?php

namespace App\Http\Controllers\Ops\Billing;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\OrderSearch;
use App\Models\Payment;
use App\Models\SystemSetting;
use App\Services\Billing;
use App\Services\Notifier;
use App\Services\Reports;
use App\Support\Audit;
use App\Support\DateFormat;
use App\Support\Money;
use App\Support\Phone;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** Operations Console billing (Part 8). */
class BillingController extends Controller
{
    public function __construct(private readonly Billing $billing) {}

    public function overview(): View
    {
        $ageing = $this->billing->ageing();
        $companies = Company::orderBy('name')->get();

        return view('ops.billing.overview', [
            'ageing' => $ageing,
            'outstanding' => $ageing->sum('total'),
            'overdue' => $ageing->sum(fn ($row) => $row['total'] - $row['buckets']['current']),
            'unbilled' => $companies->sum(fn ($c) => $this->billing->unbilledTotal($c)),
            'drafts' => Invoice::where('status', 'draft')->count(),
            'review' => $this->billing->reopenedForReview()->count(),
            'paidThisMonth' => Payment::where('paid_on', '>=', now()->startOfMonth())->get()->sum(fn ($p) => Money::cents($p->amount)),
        ]);
    }

    public function unbilled(Request $request): View
    {
        $until = $this->date($request->query('until')) ?? now()->subMonthNoOverflow()->endOfMonth()->toImmutable();
        $from = $this->date($request->query('from')) ?? $until->startOfMonth();

        $rows = Company::orderBy('name')->get()->map(fn (Company $c) => [
            'company' => $c,
            'searches' => $this->billing->unbilledSearches($c, $until, $from),
            'packages' => $this->billing->unbilledPackages($c, $until, $from),
            'total' => $this->billing->unbilledTotal($c, $until, $from),
        ])->filter(fn ($r) => $r['total'] > 0 || $r['searches']->isNotEmpty() || $r['packages']->isNotEmpty())->values();
        $older = $this->billing->unbilledBefore($from);

        $changed = $this->billing->reopenedForReview()->count();

        return view('ops.billing.unbilled', compact('rows', 'from', 'until', 'older', 'changed'));
    }

    public function createDrafts(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'companies' => ['required', 'array', 'min:1'],
            'companies.*' => ['integer', Rule::exists('companies', 'id')],
            'from' => ['required', 'string'], 'until' => ['required', 'string'],
        ], ['companies.required' => 'Choose at least one client.']);
        [$from, $until] = [$this->date($data['from']), $this->date($data['until'])];
        abort_unless($from && $until, 422);

        $created = 0;
        foreach (Company::whereIn('id', $data['companies'])->get() as $company) {
            if ($this->billing->unbilledTotal($company, $until, $from) > 0 || $this->billing->unbilledSearches($company, $until, $from)->isNotEmpty()) {
                $this->billing->createDraft($company, $from, $until, $request->user('staff'));
                $created++;
            }
        }

        return to_route('ops.billing.invoices', ['status' => 'draft'])->with('status', "{$created} draft ".str('invoice')->plural($created).' created. Review them, then issue.');
    }

    public function review(): View
    {
        $items = $this->billing->reopenedForReview()->map(fn (OrderSearch $s) => ['search' => $s, 'original' => $this->billing->originalInvoice($s), 'difference' => $this->billing->feeDifference($s)]);

        return view('ops.billing.review', compact('items'));
    }

    public function reviewDecision(Request $request, OrderSearch $search): RedirectResponse
    {
        abort_unless(in_array($search->billing_status, ['reopened_after_invoice', 'changed_after_invoice'], true), 404);
        $data = $request->validate(['decision' => ['required', Rule::in(['rebill', 'difference', 'no_charge'])], 'reason' => ['required', 'string', 'min:5', 'max:500']],
            ['reason.required' => 'Give a reason for the decision.', 'reason.min' => 'Give a reason of at least 5 characters.']);
        $staff = $request->user('staff');

        if ($data['decision'] === 'no_charge') {
            $this->billing->markNoFurtherCharge($search, $staff, $data['reason']);

            return back()->with('status', 'Marked as no further charge.');
        }
        $company = $search->order->company;
        if ($data['decision'] === 'difference') {
            if ($this->billing->feeDifference($search) <= 0) {
                return back()->with('warning', 'There is no unbilled difference. If the fee was lowered, use a credit memo on the original invoice.');
            }
            $invoice = Audit::withReason($data['reason'], fn () => $this->billing->createDraft($company, today()->toImmutable(), today()->toImmutable(), $staff, [], [$search->id]));

            return to_route('ops.billing.invoice', $invoice)->with('status', 'Draft created with the difference. Review it, then issue.');
        }
        if ($search->billing_status !== 'reopened_after_invoice' || ! $search->isCompleted()) {
            return back()->with('warning', 'This search is still being reworked. Bill it once it is completed again.');
        }
        $invoice = Audit::withReason($data['reason'], fn () => $this->billing->createDraft($company, today()->toImmutable(), today()->toImmutable(), $staff, [$search->id]));

        return to_route('ops.billing.invoice', $invoice)->with('status', 'Draft created with the re-check. Review it, then issue.');
    }

    public function invoices(Request $request): View|RedirectResponse
    {
        $status = array_key_exists((string) $request->query('status'), Invoice::STATUSES) ? $request->query('status') : null;

        return view('ops.billing.invoices', [
            'invoices' => Invoice::with('company')
                ->when($status, fn ($q) => $q->where('status', $status))
                ->when($request->query('status') === 'overdue', fn ($q) => $q->whereIn('status', ['issued', 'partially_paid'])->whereDate('due_date', '<', today()))
                ->when($request->integer('client'), fn ($q, $id) => $q->where('company_id', $id))
                ->latest('id')->paginate(30)->withQueryString(),
            'status' => $request->query('status'),
            'clients' => Company::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Invoice $invoice): View
    {
        return view('ops.billing.invoice', [
            'invoice' => $invoice->load(['company', 'lines.search.product', 'payments.recorder', 'creditFor', 'creditNotes']),
        ]);
    }

    public function updateLine(Request $request, Invoice $invoice, InvoiceLine $line): RedirectResponse
    {
        $data = $request->validate(['quantity' => ['required', 'numeric', 'min:0', 'max:9999'], 'unit_price' => ['required', 'numeric', 'min:-99999', 'max:99999'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);

        return $this->attempt(fn () => $this->billing->updateLine($line, (string) $data['quantity'], (string) $data['unit_price'], $request->user('staff'), $data['reason']), 'Line updated.');
    }

    public function removeLine(Request $request, Invoice $invoice, InvoiceLine $line): RedirectResponse
    {
        return $this->attempt(fn () => $this->billing->removeLine($line, $request->user('staff'), $request->input('reason')), 'Line removed. The work is back in Ready to Bill.');
    }

    public function addAdjustment(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate(['description' => ['required', 'string', 'max:255'], 'amount' => ['required', 'numeric', 'min:-99999', 'max:99999', 'not_in:0'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);

        return $this->attempt(fn () => $this->billing->addAdjustment($invoice, $data['description'], (string) $data['amount'], $request->user('staff'), $data['reason']), 'Adjustment added.');
    }

    public function updateDraft(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_unless($invoice->isDraft(), 403);
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:2000'], 'tax_rate' => ['required', 'numeric', 'min:0', 'max:50']]);
        $invoice->update($data);
        $invoice->recalculate();

        return back()->with('status', 'Draft saved.');
    }

    public function issue(Request $request, Invoice $invoice): RedirectResponse
    {
        // Round 26: staff choose the due date with the calendar; nothing is emailed.
        $request->validate(['due_date' => [Rule::requiredIf(! $invoice->isCredit()), 'nullable', 'string', 'max:20']],
            ['due_date.required' => 'Choose the due date.']);
        $due = $this->date($request->input('due_date'));
        if (! $invoice->isCredit() && ! $due) {
            return back()->withErrors(['due_date' => 'Enter the due date as MM/DD/YYYY.'])->withInput();
        }
        $again = (bool) $invoice->number;

        return $this->attempt(fn () => $this->billing->issue($invoice, $request->user('staff'), $due),
            fn () => ($invoice->fresh()->isCredit() ? 'Credit memo ' : 'Invoice ').$invoice->fresh()->number.($again ? ' issued again with your changes.' : ' issued. The client sees it in the Client Portal.'));
    }

    /** Round 26: reopen an issued invoice to correct its lines and prices; it is issued again when done. */
    public function reopen(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        return $this->attempt(fn () => $this->billing->reopenForEditing($invoice, $request->user('staff'), $data['reason']),
            'Invoice '.$invoice->number.' is open for editing. Issue it again when you are done.');
    }

    public function discard(Request $request, Invoice $invoice): RedirectResponse
    {
        try {
            $this->billing->discardDraft($invoice, $request->user('staff'));
        } catch (RuntimeException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return to_route('ops.billing.invoices')->with('status', 'Draft discarded. The work is back in Ready to Bill.');
    }

    public function credit(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate(['lines' => ['array'], 'lines.*' => ['integer'], 'amount' => ['nullable', 'numeric', 'min:0', 'max:999999'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        if (empty($data['lines']) && empty($data['amount'])) {
            return back()->withErrors(['amount' => 'Choose lines to credit or enter an amount.']);
        }
        try {
            $credit = $this->billing->createCreditNote($invoice, $data['lines'] ?? [], $data['amount'] ?? null, $request->user('staff'), $data['reason']);
        } catch (RuntimeException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return to_route('ops.billing.invoice', $credit)->with('status', 'Draft credit memo created. Review it, then issue.');
    }

    public function payment(Request $request, Invoice $invoice): RedirectResponse
    {
        $request->merge(['paid_on' => DateFormat::toIso((string) $request->input('paid_on'))]);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:'.max(0.01, (float) $invoice->balance())],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::in(array_keys(Payment::METHODS))],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], ['amount.max' => 'The payment is larger than the balance of '.Money::format($invoice->balance()).'.']);

        return $this->attempt(fn () => $this->billing->recordPayment($invoice, $data, $request->user('staff')), 'Payment recorded.');
    }

    public function deletePayment(Request $request, Invoice $invoice, Payment $payment): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason'];
        abort_unless($payment->invoice_id === $invoice->id, 404);
        $this->billing->deletePayment($payment, $request->user('staff'), $reason);

        return back()->with('status', 'Payment removed.');
    }

    public function pdf(Request $request, Invoice $invoice): Response
    {
        Audit::event('invoice_downloaded', $invoice, [], actor: $request->user('staff'));

        return self::download($invoice);
    }

    /** The invoice as a PDF download: the uploaded original, or the one generated from its lines. */
    public static function download(Invoice $invoice): Response
    {
        if (($doc = $invoice->uploadedPdf) && $doc->fileExists()) {
            return Storage::disk($doc->disk)->download($doc->path, self::fileName($invoice), ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff']);
        }

        return self::renderPdf($invoice)->download(self::fileName($invoice));
    }

    /** Upload an invoice made outside the system (round 25); the client sees it at once. */
    public function upload(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'number' => ['required', 'string', 'max:30', 'unique:invoices,number'],
            'issue_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:issue_date'],
            'total' => ['required', 'numeric', 'min:0.01', 'max:9999999'],
            'balance' => ['required', 'numeric', 'min:0', 'lte:total'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'pdf' => ['required', 'file', 'mimes:pdf', 'max:'.config('screening.upload_max_kb')],
        ], [
            'number.unique' => 'An invoice with this number already exists.',
            'due_date.after_or_equal' => 'The due date cannot be before the invoice date.',
            'balance.lte' => 'The balance due cannot be more than the invoice total.',
            'pdf.mimes' => 'Upload the invoice as a PDF.',
            'pdf.required' => 'Choose the invoice PDF.',
        ]);
        $data['issue_date'] = DateFormat::toIso($data['issue_date']) ?? $data['issue_date'];
        $data['due_date'] = DateFormat::toIso($data['due_date']) ?? $data['due_date'];
        $invoice = $this->billing->uploadInvoice(Company::findOrFail($data['company_id']), $data, $request->file('pdf'), $request->user('staff'));
        app(Notifier::class)->invoiceIssued($invoice);

        return redirect()->route('ops.billing.invoice', $invoice)->with('status', 'Invoice '.$invoice->number.' uploaded. The client can see it and has been notified.');
    }

    /** Correct an uploaded invoice after it was sent: number, dates, amounts, notes or the PDF (with a reason). */
    public function updateUploaded(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_unless($invoice->isUploaded() && ! $invoice->isDraft() && ! $invoice->isCredit() && $invoice->status !== 'void', 404);
        $data = $request->validate([
            'number' => ['required', 'string', 'max:30', Rule::unique('invoices', 'number')->ignore($invoice->id)],
            'issue_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:issue_date'],
            'total' => ['required', 'numeric', 'min:0.01', 'max:9999999'],
            'balance' => ['required', 'numeric', 'min:0', 'lte:total'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'pdf' => ['nullable', 'file', 'mimes:pdf', 'max:'.config('screening.upload_max_kb')],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'number.unique' => 'An invoice with this number already exists.',
            'due_date.after_or_equal' => 'The due date cannot be before the invoice date.',
            'balance.lte' => 'The balance due cannot be more than the invoice total.',
            'pdf.mimes' => 'Upload the invoice as a PDF.',
        ]);
        $data['issue_date'] = DateFormat::toIso($data['issue_date']) ?? $data['issue_date'];
        $data['due_date'] = DateFormat::toIso($data['due_date']) ?? $data['due_date'];
        try {
            $this->billing->updateUploadedInvoice($invoice, $data, $request->file('pdf'), $request->user('staff'), $data['reason']);
        } catch (RuntimeException $e) {
            return back()->withErrors(['balance' => $e->getMessage()])->withInput();
        }

        return redirect()->route('ops.billing.invoice', $invoice)->with('status', 'Invoice '.$data['number'].' updated. The client sees the corrected invoice.');
    }

    public function settings(): View
    {
        return view('ops.billing.settings', ['profile' => Billing::profile()]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:255'], 'address' => ['nullable', 'string', 'max:500'],
            'email' => ['nullable', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'], 'tax_id' => ['nullable', 'string', 'max:60'],
            'invoice_prefix' => ['required', 'alpha_dash', 'max:10'], 'credit_prefix' => ['required', 'alpha_dash', 'max:10', 'different:invoice_prefix'],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:120'], 'tax_rate' => ['required', 'numeric', 'min:0', 'max:50'],
            'payment_instructions' => ['nullable', 'string', 'max:1000'], 'footer' => ['nullable', 'string', 'max:500'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $data['phone'] = Phone::format($data['phone'] ?? null);
        Audit::withReason($data['reason'], fn () => SystemSetting::put('billing_profile', collect($data)->except('reason')->all()));

        return to_route('ops.billing.settings')->with('status', 'Billing details saved. They appear on new invoices.');
    }

    // ------------------------------------------------------------------ helpers

    public static function renderPdf(Invoice $invoice)
    {
        $invoice->load(['company', 'lines', 'payments', 'creditFor', 'creditNotes' => fn ($q) => $q->issued()]);
        Reports::roomForPdf();
        $pdf = Pdf::loadView('reports.invoice', ['invoice' => $invoice, 'profile' => Billing::profile(), 'generatedAt' => now()])
            ->setPaper('letter')->setOption(['isRemoteEnabled' => false, 'chroot' => base_path(), 'defaultFont' => 'DejaVu Sans', 'isPhpEnabled' => false, 'isFontSubsettingEnabled' => true]);
        $pdf->render();
        $canvas = $pdf->getDomPDF()->getCanvas();
        $canvas->page_text($canvas->get_width() - 100, $canvas->get_height() - 36, 'Page {PAGE_NUM} of {PAGE_COUNT}', $pdf->getDomPDF()->getFontMetrics()->getFont('DejaVu Sans'), 7, [0.4, 0.4, 0.4]);

        return $pdf;
    }

    public static function fileName(Invoice $invoice): string
    {
        return ($invoice->isCredit() ? 'Credit-note-' : 'Invoice-').($invoice->number ?? 'draft-'.$invoice->id).'.pdf';
    }

    private function date(?string $value): ?CarbonImmutable
    {
        $iso = DateFormat::toIso((string) $value);

        return is_string($iso) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $iso) ? CarbonImmutable::parse($iso) : null;
    }

    private function attempt(callable $action, string|callable $message): RedirectResponse
    {
        try {
            $action();
        } catch (RuntimeException|\LogicException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return back()->with('status', is_callable($message) ? $message() : $message);
    }
}
