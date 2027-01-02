<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Order;
use App\Models\OrderSearch;
use App\Models\Payment;
use App\Models\StaffUser;
use App\Models\SystemSetting;
use App\Support\Audit;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Billing (Part 8).
 *  - Billable: every COMPLETED search not yet billed (at the price fixed when
 *    ordered), its third-party fee, and fixed-price packages once the order is
 *    COMPLETED (BL-02, BL-03).
 *  - Drafts are reviewed and edited, then issued: sequential number, locked (BL-04, BL-13).
 *  - Billing status on every search: unbilled, draft, invoiced, reopened_after_invoice,
 *    changed_after_invoice (the third-party fee changed after it was invoiced, round 26), no_charge (BL-09).
 *  - Reopened invoiced work is listed for review and can be billed again (BL-10).
 */
class Billing
{
    /** Note on the payment that stands for the part paid before an invoice was uploaded. */
    public const PAID_BEFORE_UPLOAD = 'Paid before the invoice was uploaded';

    public const STATUS_LABELS = ['unbilled' => 'Unbilled', 'draft' => 'On draft invoice', 'invoiced' => 'Invoiced',
        'reopened_after_invoice' => 'Reopened After Invoice', 'changed_after_invoice' => 'Changed After Invoice', 'no_charge' => 'No Charge'];

    /** Statuses of searches already billed on an invoice (issued or being edited). */
    public const BILLED = ['invoiced', 'reopened_after_invoice', 'changed_after_invoice'];

    public static function profile(): array
    {
        return array_merge([
            'business_name' => 'Data At Ease', 'address' => '', 'email' => '', 'phone' => '', 'tax_id' => '',
            'invoice_prefix' => 'INV', 'credit_prefix' => 'CN', 'payment_terms_days' => 30, 'tax_rate' => 0,
            'payment_instructions' => '', 'footer' => 'Thank you for your business.',
        ], (array) SystemSetting::get('billing_profile', []));
    }

    // ------------------------------------------------------------------ what can be billed

    /**
     * Completed, unbilled searches of a company completed in a period (from is optional: without it,
     * everything up to the end date). Grouped by applicant (order), then by completion (round 26).
     */
    public function unbilledSearches(Company $company, ?CarbonInterface $until = null, ?CarbonInterface $from = null): Collection
    {
        return OrderSearch::query()->with(['product', 'order.applicant'])
            ->whereHas('order', fn ($q) => $q->where('company_id', $company->id))
            ->where('status', 'completed')->where('billing_status', 'unbilled')
            ->when($until, fn ($q) => $q->where('completed_at', '<=', $until->endOfDay()))
            ->when($from, fn ($q) => $q->where('completed_at', '>=', $from->startOfDay()))
            ->orderBy('order_id')->orderBy('completed_at')->orderBy('id')->get();
    }

    /** Fixed-price packages of completed orders not billed yet. */
    public function unbilledPackages(Company $company, ?CarbonInterface $until = null, ?CarbonInterface $from = null): Collection
    {
        return Order::forCompany($company)->with(['applicant', 'bundle'])->where('status', 'completed')
            ->whereNotNull('bundle_price')->where('bundle_billing_status', 'unbilled')
            ->when($until, fn ($q) => $q->where('completed_at', '<=', $until->endOfDay()))
            ->when($from, fn ($q) => $q->where('completed_at', '>=', $from->startOfDay()))->orderBy('id')->get();
    }

    /**
     * Unbilled work completed before a date, across all clients: shown as a reminder on Ready to Bill
     * so nothing is forgotten when the period starts later (round 26).
     *
     * @return array{count: int, earliest: ?CarbonInterface}
     */
    public function unbilledBefore(CarbonInterface $from): array
    {
        $searches = OrderSearch::where('status', 'completed')->where('billing_status', 'unbilled')->where('completed_at', '<', $from->startOfDay());
        $packages = Order::where('status', 'completed')->whereNotNull('bundle_price')->where('bundle_billing_status', 'unbilled')->where('completed_at', '<', $from->startOfDay());
        $earliest = collect([(clone $searches)->min('completed_at'), (clone $packages)->min('completed_at')])->filter()->min();

        return ['count' => $searches->count() + $packages->count(), 'earliest' => $earliest ? Carbon::parse($earliest) : null];
    }

    /** Invoiced work that was reopened, or whose third-party fee changed after the invoice: needs a decision (BL-10, round 26). */
    public function reopenedForReview(?Company $company = null): Collection
    {
        return OrderSearch::query()->with(['product', 'order.applicant', 'order.company'])
            ->whereIn('billing_status', ['reopened_after_invoice', 'changed_after_invoice'])
            ->when($company, fn ($q) => $q->whereHas('order', fn ($o) => $o->where('company_id', $company->id)))
            ->get();
    }

    /** Total of what would be billed for a company (searches, fees, packages). */
    public function unbilledTotal(Company $company, ?CarbonInterface $until = null, ?CarbonInterface $from = null): int
    {
        $searches = $this->unbilledSearches($company, $until, $from)->sum(fn (OrderSearch $s) => Money::times($s->quantity, $s->unit_price) + Money::cents($s->third_party_fee));

        return $searches + $this->unbilledPackages($company, $until, $from)->sum(fn (Order $o) => Money::cents($o->bundle_price));
    }

    /** Third-party fee already billed for a search: fee lines on invoices that are not void (round 26). */
    public function billedFee(OrderSearch $search): int
    {
        return InvoiceLine::where('order_search_id', $search->id)->where('kind', 'fee')
            ->whereHas('invoice', fn ($q) => $q->where('type', 'invoice')->where('status', '!=', 'void'))
            ->get()->sum(fn ($l) => Money::cents($l->amount));
    }

    /** Third-party fee not billed yet on invoiced work (negative when the fee was lowered). */
    public function feeDifference(OrderSearch $search): int
    {
        return Money::cents($search->third_party_fee) - $this->billedFee($search);
    }

    /**
     * After the third-party fee of a search changes (round 26): a draft invoice holding the search is
     * updated; on invoiced work the change is flagged under Changes After Invoice so the difference is
     * billed (or waived) and never lost.
     */
    public function feeChanged(OrderSearch $search, StaffUser $staff): void
    {
        $search->refresh();
        $draft = InvoiceLine::where('order_search_id', $search->id)->whereIn('kind', ['search', 'fee'])
            ->whereHas('invoice', fn ($q) => $q->where('type', 'invoice')->where('status', 'draft'))->latest('id')->first()?->invoice;
        if ($draft) {
            $this->syncDraftFee($draft, $search);

            return;
        }
        if (! in_array($search->billing_status, ['invoiced', 'changed_after_invoice'], true)) {
            return;
        }
        $status = $this->feeDifference($search) !== 0 ? 'changed_after_invoice' : 'invoiced';
        if ($status !== $search->billing_status) {
            $search->update(['billing_status' => $status]);
        }
    }

    private function syncDraftFee(Invoice $invoice, OrderSearch $search): void
    {
        DB::transaction(function () use ($invoice, $search) {
            $lines = $invoice->lines()->where('order_search_id', $search->id)->get();
            $feeLine = $lines->firstWhere('kind', 'fee');
            $onlyFee = $lines->count() === 1 && $feeLine;
            // Whatever is billed for this fee on other invoices stays there; this draft carries the rest.
            $amount = Money::cents($search->third_party_fee) - ($this->billedFee($search) - ($feeLine ? Money::cents($feeLine->amount) : 0));
            if ($amount <= 0 && $feeLine && $onlyFee && $feeLine->is_rebill) {
                // A difference-only line with nothing left to bill: the search is billed as before.
                $feeLine->delete();
                $search->update(['billing_status' => 'invoiced']);
            } elseif ($amount <= 0 && $feeLine && ! $onlyFee) {
                $feeLine->delete();
            } elseif ($feeLine) {
                $amount = max(0, $amount);
                $feeLine->update(['unit_price' => Money::decimal($amount), 'amount' => Money::decimal($amount),
                    'description' => $this->feeDescription($search, $feeLine->is_rebill, $feeLine->is_rebill ? $this->originalInvoice($search) : null)]);
            } elseif ($amount > 0) {
                $base = $lines->first();
                $invoice->lines()->create(['order_id' => $search->order_id, 'order_search_id' => $search->id, 'kind' => 'fee',
                    'sort' => ($base?->sort ?? (int) $invoice->lines()->max('sort')) + 1,
                    'description' => $this->feeDescription($search, (bool) $base?->is_rebill, $base?->is_rebill ? $this->originalInvoice($search) : null),
                    'quantity' => 1, 'unit_price' => Money::decimal($amount), 'amount' => Money::decimal($amount), 'is_rebill' => (bool) $base?->is_rebill]);
            }
            $invoice->recalculate();
        });
    }

    private function feeDescription(OrderSearch $search, bool $additional, ?Invoice $original = null): string
    {
        $who = $search->order->applicant->fullName().' ('.$search->order->reference.')';

        return ($additional ? 'Additional third-party fee' : 'Third-party fee').($search->third_party_note ? ' ('.$search->third_party_note.')' : '')
            .($additional && $original ? ', after invoice '.$original->number : '').': '.$search->product->name.' – '.$who;
    }

    /** The original invoice a search was billed on. */
    public function originalInvoice(OrderSearch $search): ?Invoice
    {
        return InvoiceLine::where('order_search_id', $search->id)->whereIn('kind', ['search'])
            ->whereHas('invoice', fn ($q) => $q->issued()->where('type', 'invoice'))->latest('id')->first()?->invoice;
    }

    // ------------------------------------------------------------------ drafts

    /**
     * Create a draft invoice for a company with everything billable completed from $from to $until,
     * plus any reopened searches chosen for re-billing, and fee differences on invoiced work (round 26).
     */
    public function createDraft(Company $company, CarbonInterface $from, CarbonInterface $until, StaffUser $staff, array $rebillSearchIds = [], array $differenceSearchIds = []): Invoice
    {
        return DB::transaction(function () use ($company, $from, $until, $staff, $rebillSearchIds, $differenceSearchIds) {
            $profile = self::profile();
            $invoice = Invoice::create([
                'type' => 'invoice', 'company_id' => $company->id, 'status' => 'draft',
                'period_start' => $from, 'period_end' => $until, 'currency' => config('screening.currency'),
                'tax_rate' => $profile['tax_rate'], 'created_by' => $staff->id,
            ]);
            $sort = 0;

            foreach ($this->unbilledPackages($company, $until, $from) as $order) {
                $invoice->lines()->create(['order_id' => $order->id, 'kind' => 'package', 'sort' => $sort += 10,
                    'description' => 'Package: '.($order->bundle?->name ?? 'package').' – '.$order->applicant->fullName().' ('.$order->reference.')',
                    'quantity' => 1, 'unit_price' => $order->bundle_price, 'amount' => $order->bundle_price]);
                $order->forceFill(['bundle_billing_status' => 'draft'])->save();
            }

            $searches = $this->unbilledSearches($company, $until, $from);
            $rebill = OrderSearch::with(['product', 'order.applicant'])->whereIn('id', $rebillSearchIds)->where('billing_status', 'reopened_after_invoice')
                ->whereHas('order', fn ($q) => $q->where('company_id', $company->id))->where('status', 'completed')->get();

            foreach ($searches->concat($rebill) as $search) {
                $isRebill = $search->billing_status === 'reopened_after_invoice';
                $this->addSearchLines($invoice, $search, $sort, $isRebill);
                $search->update(['billing_status' => 'draft']);
            }

            $differences = OrderSearch::with(['product', 'order.applicant'])->whereIn('id', $differenceSearchIds)
                ->whereIn('billing_status', ['reopened_after_invoice', 'changed_after_invoice'])
                ->whereHas('order', fn ($q) => $q->where('company_id', $company->id))->get();
            foreach ($differences as $search) {
                $difference = $this->feeDifference($search);
                if ($difference <= 0) {
                    continue;
                }
                $invoice->lines()->create(['order_id' => $search->order_id, 'order_search_id' => $search->id, 'kind' => 'fee', 'sort' => $sort += 10,
                    'description' => $this->feeDescription($search, true, $this->originalInvoice($search)),
                    'quantity' => 1, 'unit_price' => Money::decimal($difference), 'amount' => Money::decimal($difference), 'is_rebill' => true]);
                $search->update(['billing_status' => 'draft']);
            }
            if ($invoice->lines()->count() === 0) {
                throw new RuntimeException('Nothing to bill: the difference is already billed.');
            }

            $invoice->recalculate();
            Audit::event('invoice_draft_created', $invoice, ['lines' => $invoice->lines()->count()], actor: $staff);

            return $invoice;
        });
    }

    private function addSearchLines(Invoice $invoice, OrderSearch $search, int &$sort, bool $rebill = false): void
    {
        $who = $search->order->applicant->fullName().' ('.$search->order->reference.')';
        if (! $search->in_package || $rebill) {
            $price = $search->in_package ? $search->product->priceFor($invoice->company) ?? 0 : $search->unit_price;
            $invoice->lines()->create(['order_id' => $search->order_id, 'order_search_id' => $search->id, 'kind' => 'search', 'sort' => $sort += 10,
                'description' => ($rebill ? 'Re-check: ' : '').$search->product->name.' – '.$who,
                'quantity' => $search->quantity, 'unit_price' => $price ?? 0,
                'amount' => Money::decimal(Money::times($search->quantity, $price ?? 0)), 'is_rebill' => $rebill]);
        }
        // A re-check bills the fee only for what was not billed before (round 26: never the same fee twice).
        $fee = $rebill ? $this->feeDifference($search) : Money::cents($search->third_party_fee);
        if ($fee > 0) {
            $invoice->lines()->create(['order_id' => $search->order_id, 'order_search_id' => $search->id, 'kind' => 'fee', 'sort' => $sort += 10,
                'description' => $this->feeDescription($search, $rebill, $rebill ? $this->originalInvoice($search) : null),
                'quantity' => 1, 'unit_price' => Money::decimal($fee), 'amount' => Money::decimal($fee), 'is_rebill' => $rebill]);
        }
    }

    public function addAdjustment(Invoice $invoice, string $description, string $amount, StaffUser $staff, string $reason): InvoiceLine
    {
        $this->assertDraft($invoice);
        $line = Audit::withReason($reason, fn () => $invoice->lines()->create(['kind' => 'adjustment', 'description' => $description, 'quantity' => 1,
            'unit_price' => $amount, 'amount' => Money::decimal(Money::cents($amount)), 'sort' => (int) $invoice->lines()->max('sort') + 10]));
        $invoice->recalculate();

        return $line;
    }

    /** Change quantity or price of a draft line (BL-11, BL-12). */
    public function updateLine(InvoiceLine $line, string $quantity, string $unitPrice, StaffUser $staff, string $reason): void
    {
        $this->assertDraft($line->invoice);
        Audit::withReason($reason, fn () => $line->update(['quantity' => $quantity, 'unit_price' => $unitPrice,
            'amount' => Money::decimal(Money::times($quantity, $unitPrice))]));
        $line->invoice->recalculate();
    }

    /** Remove a line from a draft: its search returns to the list of work to bill. */
    public function removeLine(InvoiceLine $line, StaffUser $staff, ?string $reason = null): void
    {
        $invoice = $line->invoice;
        $this->assertDraft($invoice);
        DB::transaction(function () use ($line, $invoice, $reason) {
            if ($line->order_search_id && $invoice->lines()->where('order_search_id', $line->order_search_id)->count() === 1) {
                // A re-check returns to Reopened After Invoice; a fee difference alone to Changed After Invoice (round 26).
                $line->search?->update(['billing_status' => ! $line->is_rebill ? 'unbilled' : ($line->kind === 'fee' ? 'changed_after_invoice' : 'reopened_after_invoice')]);
            }
            if ($line->kind === 'package') {
                $line->order?->forceFill(['bundle_billing_status' => 'unbilled'])->save();
            }
            Audit::withReason($reason, fn () => $line->delete());
            $invoice->recalculate();
        });
    }

    /** Delete a draft completely: everything on it becomes billable again. */
    public function discardDraft(Invoice $invoice, StaffUser $staff): void
    {
        $this->assertDraft($invoice);
        if ($invoice->number) {
            throw new RuntimeException('This invoice was reopened for editing: issue it again when you are done. It cannot be discarded.');
        }
        DB::transaction(function () use ($invoice, $staff) {
            foreach ($invoice->lines()->get() as $line) {
                $this->removeLine($line, $staff);
            }
            $invoice->delete();
        });
    }

    // ------------------------------------------------------------------ issue, credit, pay

    /**
     * Issue a draft, or issue again an invoice reopened for editing (round 26: it keeps its number and
     * invoice date, and its payments). The due date is chosen by staff; without one, the payment terms apply.
     */
    public function issue(Invoice $invoice, StaffUser $staff, ?CarbonInterface $dueDate = null): Invoice
    {
        $this->assertDraft($invoice);
        if ($invoice->lines()->count() === 0) {
            throw new RuntimeException('An invoice needs at least one line.');
        }
        $profile = self::profile();
        if ($invoice->number) {
            return $this->reissue($invoice, $staff, $dueDate);
        }
        if ($dueDate && ! $invoice->isCredit() && $dueDate->lt(today())) {
            throw new RuntimeException('The due date cannot be before today.');
        }

        DB::transaction(function () use ($invoice, $staff, $profile, $dueDate) {
            $invoice->recalculate();
            $prefix = $invoice->isCredit() ? $profile['credit_prefix'] : $profile['invoice_prefix'];
            $year = now()->format('Y');
            $last = Invoice::withTrashed()->where('number', 'like', "{$prefix}-{$year}-%")->lockForUpdate()->pluck('number')
                ->map(fn ($n) => (int) substr($n, strrpos($n, '-') + 1))->max() ?? 0;

            $invoice->forceFill([
                'number' => sprintf('%s-%s-%04d', $prefix, $year, $last + 1),
                'status' => 'issued', 'issue_date' => today(), 'issued_at' => now(), 'issued_by' => $staff->id,
                'due_date' => $invoice->isCredit() ? today() : ($dueDate ?? today()->addDays((int) $profile['payment_terms_days'])),
            ])->save();

            if (! $invoice->isCredit()) {
                foreach ($invoice->lines()->whereNotNull('order_search_id')->pluck('order_search_id')->unique() as $id) {
                    OrderSearch::whereKey($id)->update(['billing_status' => 'invoiced']);
                }
                Order::whereIn('id', $invoice->lines()->where('kind', 'package')->pluck('order_id'))->update(['bundle_billing_status' => 'invoiced']);
            }
            Audit::event('invoice_issued', $invoice, ['number' => $invoice->number, 'total' => $invoice->total], actor: $staff);
        });

        $invoice = $invoice->fresh();
        $invoice->isCredit() ? $this->settleAfterCredit($invoice) : app(Notifier::class)->invoiceIssued($invoice);

        return $invoice->fresh();
    }

    /**
     * Reopen an issued invoice to correct it (round 26, like reopening a report): it becomes editable
     * again (lines, prices, adjustments) and keeps its number, invoice date and payments. The client
     * does not see it until it is issued again.
     */
    public function reopenForEditing(Invoice $invoice, StaffUser $staff, string $reason): void
    {
        if ($invoice->isDraft() || $invoice->isCredit() || $invoice->isUploaded() || $invoice->status === 'void') {
            throw new RuntimeException('Only an issued invoice can be reopened for editing.');
        }
        Audit::withReason($reason, fn () => $invoice->forceFill(['status' => 'draft'])->save());
        Audit::event('invoice_reopened', $invoice, ['number' => $invoice->number], actor: $staff, reason: $reason);
    }

    private function reissue(Invoice $invoice, StaffUser $staff, ?CarbonInterface $dueDate): Invoice
    {
        $due = $dueDate ?? $invoice->due_date;
        if ($due && $invoice->issue_date && $due->lt($invoice->issue_date)) {
            throw new RuntimeException('The due date cannot be before the invoice date.');
        }
        DB::transaction(function () use ($invoice, $staff, $due) {
            $invoice->recalculate();
            $invoice->forceFill(['status' => 'issued', 'due_date' => $due])->save();
            OrderSearch::whereIn('id', $invoice->lines()->whereNotNull('order_search_id')->pluck('order_search_id')->unique())
                ->where('billing_status', 'draft')->update(['billing_status' => 'invoiced']);
            Order::whereIn('id', $invoice->lines()->where('kind', 'package')->pluck('order_id'))->update(['bundle_billing_status' => 'invoiced']);
            $this->refreshPaid($invoice);
            Audit::event('invoice_reissued', $invoice, ['number' => $invoice->number, 'total' => $invoice->fresh()->total], actor: $staff);
        });

        return $invoice->fresh();
    }

    /** Draft credit memo against an issued invoice: whole invoice or chosen lines (BL-04, BL-13). */
    public function createCreditNote(Invoice $invoice, array $lineIds, ?string $amount, StaffUser $staff, string $reason): Invoice
    {
        if ($invoice->isDraft() || $invoice->isCredit()) {
            throw new RuntimeException('Credit memos are raised against issued invoices.');
        }

        return DB::transaction(function () use ($invoice, $lineIds, $amount, $staff, $reason) {
            $credit = Invoice::create(['type' => 'credit_note', 'company_id' => $invoice->company_id, 'credit_for_invoice_id' => $invoice->id,
                'status' => 'draft', 'currency' => $invoice->currency, 'tax_rate' => $invoice->tax_rate, 'created_by' => $staff->id,
                'notes' => 'Credit for invoice '.$invoice->number.': '.$reason]);
            $sort = 0;
            foreach ($invoice->lines()->whereIn('id', $lineIds)->get() as $line) {
                $credit->lines()->create(['order_id' => $line->order_id, 'order_search_id' => $line->order_search_id, 'kind' => 'credit',
                    'description' => 'Credit: '.$line->description, 'quantity' => $line->quantity, 'unit_price' => -1 * (float) $line->unit_price,
                    'amount' => Money::decimal(-Money::cents($line->amount)), 'sort' => $sort += 10]);
            }
            if ($amount !== null && $amount !== '' && Money::cents($amount) > 0) {
                $credit->lines()->create(['kind' => 'credit', 'description' => 'Credit: '.$reason, 'quantity' => 1,
                    'unit_price' => Money::decimal(-Money::cents($amount)), 'amount' => Money::decimal(-Money::cents($amount)), 'sort' => $sort += 10]);
            }
            $credit->recalculate();
            Audit::event('credit_note_drafted', $credit, ['for' => $invoice->number], $reason, $staff);

            return $credit;
        });
    }

    /**
     * An invoice prepared outside the system, uploaded as a PDF (round 25). It is issued at once, so the
     * client sees it, and it is tracked like any other: balance due, due date, overdue reminders,
     * payments. One line carries the total; any amount already paid is recorded as a payment.
     *
     * @param  array{number: string, issue_date: string, due_date: string, total: string, balance: string, notes?: ?string}  $data
     */
    public function uploadInvoice(Company $company, array $data, UploadedFile $pdf, StaffUser $staff): Invoice
    {
        return DB::transaction(function () use ($company, $data, $pdf, $staff) {
            $total = Money::cents($data['total']);
            $balance = Money::cents($data['balance']);
            $invoice = Invoice::create([
                'number' => $data['number'], 'type' => 'invoice', 'company_id' => $company->id, 'status' => 'issued',
                'issue_date' => $data['issue_date'], 'due_date' => $data['due_date'], 'currency' => 'USD',
                'subtotal' => Money::decimal($total), 'tax_rate' => 0, 'tax' => 0, 'total' => Money::decimal($total), 'amount_paid' => 0,
                'notes' => $data['notes'] ?? null, 'created_by' => $staff->id, 'issued_by' => $staff->id, 'issued_at' => now(),
            ]);
            $invoice->lines()->create(['kind' => 'fee', 'description' => 'Invoice '.$data['number'].' (see the PDF)', 'quantity' => 1,
                'unit_price' => Money::decimal($total), 'amount' => Money::decimal($total), 'sort' => 1]);
            $doc = Document::store($invoice, $pdf, 'invoice_pdf', $staff);
            if ($total - $balance > 0) {
                $invoice->payments()->create(['company_id' => $company->id, 'amount' => Money::decimal($total - $balance), 'paid_on' => $data['issue_date'],
                    'method' => 'other', 'note' => self::PAID_BEFORE_UPLOAD, 'recorded_by' => $staff->id]);
            }
            $this->refreshPaid($invoice);
            Audit::event('invoice_uploaded', $invoice, ['number' => $invoice->number, 'total' => $invoice->total, 'balance' => Money::decimal($balance), 'due' => $data['due_date'], 'document' => $doc->uuid], actor: $staff);

            return $invoice->fresh();
        });
    }

    /**
     * Correct an uploaded invoice after it was sent (wrong file, number, amount or dates).
     * The balance due is kept by adjusting the "paid before upload" amount; payments recorded
     * since stay as they are. The earlier values and file stay in the audit history.
     */
    public function updateUploadedInvoice(Invoice $invoice, array $data, ?UploadedFile $pdf, StaffUser $staff, string $reason): Invoice
    {
        return DB::transaction(function () use ($invoice, $data, $pdf, $staff, $reason) {
            $total = Money::cents($data['total']);
            $balance = Money::cents($data['balance']);
            $prior = $invoice->payments()->where('note', self::PAID_BEFORE_UPLOAD)->get();
            $recorded = $invoice->payments()->whereNotIn('id', $prior->pluck('id'))->get()->sum(fn ($p) => Money::cents($p->amount));
            $before = $total - $balance - $recorded;
            if ($before < 0) {
                throw new RuntimeException('The balance due cannot be more than the total minus the payments already recorded ('.Money::format(Money::decimal($recorded)).').');
            }

            Audit::withReason($reason, function () use ($invoice, $data, $total, $pdf, $staff, $prior, $before) {
                $invoice->update([
                    'number' => $data['number'], 'issue_date' => $data['issue_date'], 'due_date' => $data['due_date'],
                    'subtotal' => Money::decimal($total), 'total' => Money::decimal($total), 'notes' => $data['notes'] ?? null,
                ]);
                $line = $invoice->lines()->orderBy('sort')->first();
                // The single line of an uploaded invoice mirrors its total (issued lines are otherwise locked).
                $line && InvoiceLine::whereKey($line->id)->update(['description' => 'Invoice '.$data['number'].' (see the PDF)', 'unit_price' => Money::decimal($total), 'amount' => Money::decimal($total)]);
                $prior->each->delete();
                if ($before > 0) {
                    $invoice->payments()->create(['company_id' => $invoice->company_id, 'amount' => Money::decimal($before), 'paid_on' => $data['issue_date'],
                        'method' => 'other', 'note' => self::PAID_BEFORE_UPLOAD, 'recorded_by' => $staff->id]);
                }
                $doc = $pdf ? Document::store($invoice, $pdf, 'invoice_pdf', $staff) : null;
                Audit::event('invoice_corrected', $invoice, ['number' => $data['number'], 'total' => Money::decimal($total), 'balance' => $data['balance'], 'due' => $data['due_date'], 'new_file' => $doc?->uuid], actor: $staff);
            });
            $this->refreshPaid($invoice);

            return $invoice->fresh();
        });
    }

    public function recordPayment(Invoice $invoice, array $data, StaffUser $staff): Payment
    {
        if (! in_array($invoice->status, ['issued', 'partially_paid'], true) || $invoice->isCredit()) {
            throw new RuntimeException('Payments are recorded against issued, unpaid invoices.');
        }

        return DB::transaction(function () use ($invoice, $data, $staff) {
            $payment = $invoice->payments()->create($data + ['company_id' => $invoice->company_id, 'recorded_by' => $staff->id]);
            $this->refreshPaid($invoice);

            return $payment;
        });
    }

    public function deletePayment(Payment $payment, StaffUser $staff, string $reason): void
    {
        DB::transaction(function () use ($payment, $reason) {
            Audit::withReason($reason, fn () => $payment->delete());
            $this->refreshPaid($payment->invoice);
        });
    }

    private function refreshPaid(Invoice $invoice): void
    {
        $paid = $invoice->payments()->get()->sum(fn ($p) => Money::cents($p->amount));
        $invoice->forceFill(['amount_paid' => Money::decimal($paid)])->save();
        $balance = Money::cents($invoice->fresh()->balance());
        $invoice->forceFill(['status' => $balance <= 0 ? 'paid' : ($paid > 0 ? 'partially_paid' : 'issued')])->save();
    }

    /** Issued credit memos also settle the invoice they belong to. */
    public function settleAfterCredit(Invoice $credit): void
    {
        if ($credit->creditFor) {
            $this->refreshPaid($credit->creditFor);
        }
    }

    /** Decide on reopened or changed, already-invoiced work without billing it again. */
    public function markNoFurtherCharge(OrderSearch $search, StaffUser $staff, string $reason): void
    {
        Audit::withReason($reason, fn () => $search->update(['billing_status' => 'invoiced']));
    }

    public function setNoCharge(OrderSearch $search, bool $noCharge, StaffUser $staff, string $reason): void
    {
        if (in_array($search->billing_status, ['draft', ...self::BILLED], true)) {
            throw new RuntimeException('This search is already on an invoice.');
        }
        Audit::withReason($reason, fn () => $search->update(['billing_status' => $noCharge ? 'no_charge' : 'unbilled']));
    }

    /** Quantity and price overrides on a search (BL-11, BL-12), before it is invoiced. */
    public function overrideSearch(OrderSearch $search, int $quantity, string $unitPrice, StaffUser $staff, string $reason): void
    {
        if (in_array($search->billing_status, ['draft', ...self::BILLED], true)) {
            throw new RuntimeException('This search is already on an invoice. Change the draft line, or use a credit memo.');
        }
        Audit::withReason($reason, fn () => $search->update(['quantity' => $quantity, 'unit_price' => $unitPrice]));
        $search->log('fee', $staff, 'Billing: '.$quantity.' × '.Money::format($unitPrice).' · '.Str::ucfirst($reason));
    }

    // ------------------------------------------------------------------ balances

    /** Outstanding balance and ageing buckets per company (BL-06). */
    public function ageing(?Company $company = null): Collection
    {
        $open = Invoice::with('company')->where('type', 'invoice')->whereIn('status', ['issued', 'partially_paid'])
            ->when($company, fn ($q) => $q->where('company_id', $company->id))->get();

        return $open->groupBy('company_id')->map(function ($invoices) {
            $buckets = ['current' => 0, '1_30' => 0, '31_60' => 0, '61_90' => 0, '90_plus' => 0];
            foreach ($invoices as $inv) {
                $days = $inv->daysOverdue();
                $key = match (true) {
                    $days === 0 => 'current', $days <= 30 => '1_30', $days <= 60 => '31_60', $days <= 90 => '61_90', default => '90_plus'
                };
                $buckets[$key] += Money::cents($inv->balance());
            }

            return ['company' => $invoices->first()->company, 'buckets' => $buckets, 'total' => array_sum($buckets), 'count' => $invoices->count()];
        })->sortByDesc('total')->values();
    }

    private function assertDraft(Invoice $invoice): void
    {
        if (! $invoice->isDraft()) {
            throw new RuntimeException('Issued invoices are locked. Use a credit memo or an adjustment on the next invoice.');
        }
    }
}
