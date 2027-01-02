@php use App\Support\Money; $manage = auth('staff')->user()->can('billing.manage');
    $editable = $manage && $invoice->uploadedPdf && ! $invoice->isDraft() && ! $invoice->isCredit() && $invoice->status !== 'void';
    $editing = old('_form') === 'edit-invoice';
    // Round 26: generated invoices can be reopened to correct them, then issued again (same number and date).
    $reopenable = $manage && ! $invoice->uploadedPdf && ! $invoice->isDraft() && ! $invoice->isCredit() && $invoice->status !== 'void';
    $reopened = $invoice->isDraft() && $invoice->number;
    $suggestedDue = $invoice->due_date ?? today()->addDays((int) \App\Services\Billing::profile()['payment_terms_days']); @endphp
<x-layouts.ops :title="$invoice->label()">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('ops.billing.invoices') }}">Invoices</a> <span>/</span> <span>{{ $invoice->label() }}</span></div>
            <h1>{{ $invoice->label() }}</h1>
            <p class="row"><x-invoice-status :invoice="$invoice" /> <a href="{{ route('ops.clients.show', $invoice->company) }}">{{ $invoice->company->name }}</a>
                @if ($invoice->creditFor) · Credit for <a href="{{ route('ops.billing.invoice', $invoice->creditFor) }}">{{ $invoice->creditFor->number }}</a>@endif
                @if ($invoice->period_start) · Period {{ $invoice->period_start->appDate() }} – {{ $invoice->period_end?->appDate() }}@endif</p>
        </div>
        <div class="page-actions">
            @if ($editable)<button type="button" class="btn" data-modal-open="edit-invoice"><x-icon name="pencil" /> Edit Invoice</button>@endif
            @if ($reopenable)<button type="button" class="btn" data-modal-open="reopen-invoice"><x-icon name="pencil" /> Edit Invoice</button>@endif
            <a href="{{ route('ops.billing.invoice.pdf', $invoice) }}" class="btn"><x-icon name="download" /> PDF{{ $invoice->isDraft() ? ' Preview' : '' }}</a>
            @if ($invoice->isDraft() && $manage)
                @unless ($reopened)<form method="POST" action="{{ route('ops.billing.invoice.discard', $invoice) }}" data-confirm="Discard this draft? Its work returns to Ready to Bill.">@csrf @method('DELETE')<button type="submit" class="btn btn-ghost"><x-icon name="trash" /> Discard Draft</button></form>@endunless
                @if ($invoice->isCredit())
                    <form method="POST" action="{{ route('ops.billing.invoice.issue', $invoice) }}" data-confirm="Issue this credit memo? It gets its number and is applied to invoice {{ $invoice->creditFor?->number }}.">@csrf<button type="submit" class="btn btn-primary"><x-icon name="check" /> Issue</button></form>
                @else
                    <button type="button" class="btn btn-primary" data-modal-open="issue-invoice"><x-icon name="check" /> {{ $reopened ? 'Issue Again' : 'Issue' }}</button>
                @endif
            @endif
        </div>
    </div>

    @if ($invoice->isDraft())
        @if ($reopened)
            <div class="alert alert-warning"><x-icon name="pencil" /><span>Editing issued invoice {{ $invoice->number }}: change lines, quantities, prices or adjustments, then choose Issue Again. It keeps its number, invoice date and payments. The client cannot see it until it is issued again.</span></div>
        @else
            <div class="alert alert-info"><x-icon name="info" /><span>Draft: review the lines, change quantities or prices (with a reason), add adjustments, then issue. The client cannot see drafts.</span></div>
        @endif
    @else
        @if ($invoice->uploadedPdf)
            <div class="alert alert-info"><x-icon name="file" /><span>Uploaded invoice: the PDF is the original. Download it with the PDF button.@if ($editable) Attached the wrong file or typed a wrong amount, number or date? Use Edit Invoice.@endif</span></div>
        @else
            <div class="alert alert-info"><x-icon name="lock" /><span>Issued {{ $invoice->issued_at?->appDateTime() }}.@if ($reopenable) Missed something? Use Edit Invoice to correct it and issue it again.@endif</span></div>
        @endif
    @endif

    <div class="grid grid-3">
        <div class="span-2 stack">
            <div class="table-wrap">
                <div class="table-scroll">
                    <table class="table">
                        <thead><tr><th>Description</th><th class="text-right">Qty</th><th class="text-right">Unit Price</th><th class="text-right">Amount</th>@if ($invoice->isDraft() && $manage)<th></th>@endif</tr></thead>
                        <tbody>
                        @forelse ($invoice->lines as $line)
                            <tr>
                                <td>{{ $line->description }}@if ($line->is_rebill) <span class="badge badge-ongoing no-dot">Re-check</span>@endif<span class="cell-sub">{{ $invoice->uploadedPdf ? 'Uploaded invoice' : ucfirst($line->kind) }}@if ($line->search && $line->order) · <a href="{{ route('ops.cases.search', [$line->order, $line->search->id]) }}">Open search</a>@endif</span></td>
                                <td class="text-right num">{{ rtrim(rtrim($line->quantity, '0'), '.') }}</td>
                                <td class="text-right num">{{ Money::format($line->unit_price) }}</td>
                                <td class="text-right num">{{ Money::format($line->amount) }}</td>
                                @if ($invoice->isDraft() && $manage)
                                    <td class="text-right nowrap">
                                        <button type="button" class="btn btn-sm btn-ghost btn-icon" data-modal-open="line-{{ $line->id }}" aria-label="Edit line"><x-icon name="pencil" /></button>
                                        <form method="POST" action="{{ route('ops.billing.invoice.line.remove', [$invoice, $line]) }}" class="inline-form" data-confirm="Remove this line? Its work returns to Ready to Bill.">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-ghost btn-icon" aria-label="Remove line"><x-icon name="trash" /></button></form>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="5"><div class="empty"><p>No lines.</p></div></td></tr>
                        @endforelse
                        </tbody>
                        <tfoot class="totals">
                            <tr><td colspan="3" class="text-right">Subtotal</td><td class="text-right num">{{ Money::format($invoice->subtotal) }}</td>@if ($invoice->isDraft() && $manage)<td></td>@endif</tr>
                            @if ((float) $invoice->tax_rate)<tr><td colspan="3" class="text-right">Tax ({{ rtrim(rtrim($invoice->tax_rate, '0'), '.') }}%)</td><td class="text-right num">{{ Money::format($invoice->tax) }}</td>@if ($invoice->isDraft() && $manage)<td></td>@endif</tr>@endif
                            <tr class="grand"><td colspan="3" class="text-right">Total</td><td class="text-right num">{{ Money::format($invoice->total) }}</td>@if ($invoice->isDraft() && $manage)<td></td>@endif</tr>
                            @if (! $invoice->isDraft() && ! $invoice->isCredit())<tr><td colspan="3" class="text-right">Balance Due</td><td class="text-right num"><strong>{{ Money::format($invoice->balance()) }}</strong></td></tr>@endif
                        </tfoot>
                    </table>
                </div>
            </div>

            @if ($invoice->isDraft() && $manage)
                <form method="POST" action="{{ route('ops.billing.invoice.adjustment', $invoice) }}" class="card">
                    @csrf
                    <div class="card-header"><h3>Add an Adjustment</h3><span class="small muted">Use a negative amount for a discount</span></div>
                    <div class="card-body"><div class="grid grid-3">
                        <x-field name="description" label="Description" required />
                        <x-field name="amount" label="Amount" type="number" step="0.01" required />
                        <x-field name="reason" label="Reason" required id="adj-reason" />
                    </div></div>
                    <div class="card-footer text-right"><button type="submit" class="btn"><x-icon name="plus" /> Add</button></div>
                </form>
                <form method="POST" action="{{ route('ops.billing.invoice.update', $invoice) }}" class="card">
                    @csrf @method('PUT')
                    <div class="card-body"><div class="grid grid-2">
                        <x-field name="notes" label="Note on the Invoice" type="textarea" rows="2" :value="$invoice->notes" />
                        <x-field name="tax_rate" label="Tax rate (%)" type="number" step="0.01" min="0" max="50" :value="$invoice->tax_rate" required />
                    </div></div>
                    <div class="card-footer text-right"><button type="submit" class="btn">Save</button></div>
                </form>
            @endif
        </div>

        <div class="stack">
            @if (! $invoice->isDraft() && ! $invoice->isCredit())
                <section class="card">
                    <div class="card-header"><h3>Payments</h3></div>
                    <div class="card-body">
                        <ul class="attribution">
                            @forelse ($invoice->payments as $p)
                                <li><span><strong>{{ Money::format($p->amount) }}</strong> · {{ \App\Models\Payment::METHODS[$p->method] ?? $p->method }}@if ($p->reference) · {{ $p->reference }}@endif</span><span class="xsmall muted">{{ $p->paid_on->appDate() }} · Recorded by {{ $p->recorder?->name }}</span></li>
                            @empty
                                <li class="muted">No payments yet.</li>
                            @endforelse
                            @foreach ($invoice->creditNotes->where('status', '!=', 'draft') as $cn)
                                <li><span><strong>{{ Money::format($cn->total) }}</strong> · Credit memo <a href="{{ route('ops.billing.invoice', $cn) }}">{{ $cn->number }}</a></span></li>
                            @endforeach
                        </ul>
                        @if ($manage && in_array($invoice->status, ['issued', 'partially_paid'], true))
                            <form method="POST" action="{{ route('ops.billing.invoice.payment', $invoice) }}" class="mt-2">
                                @csrf
                                <div class="grid grid-2">
                                    <x-field name="amount" label="Amount" type="number" step="0.01" min="0.01" :value="$invoice->balance()" required />
                                    <x-field name="paid_on" label="Received On" type="date" :value="today()->toDateString()" required />
                                </div>
                                <x-field name="method" label="Method" type="select">@foreach (\App\Models\Payment::METHODS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</x-field>
                                <x-field name="reference" label="Reference (Check or Transfer Number)" />
                                <button type="submit" class="btn btn-sm btn-primary"><x-icon name="check" /> Record Payment</button>
                            </form>
                        @endif
                    </div>
                </section>
                @if ($manage)
                    <details class="card details-card">
                        <summary>Credit memo <span class="small muted">to correct this invoice</span></summary>
                        <form method="POST" action="{{ route('ops.billing.invoice.credit', $invoice) }}" class="card-body">
                            @csrf
                            <p class="small mt-0">Select the lines to credit, or enter an amount.</p>
                            <div class="stack">
                                @foreach ($invoice->lines as $line)<label class="check"><input type="checkbox" name="lines[]" value="{{ $line->id }}"> {{ \Illuminate\Support\Str::limit($line->description, 60) }} ({{ Money::format($line->amount) }})</label>@endforeach
                            </div>
                            <x-field name="amount" label="Or an Amount" type="number" step="0.01" min="0" id="credit-amount" />
                            <x-field name="reason" label="Reason" required id="credit-reason" />
                            <button type="submit" class="btn btn-sm">Create Draft Credit Memo</button>
                        </form>
                    </details>
                @endif
            @endif
            <section class="card">
                <div class="card-body small">
                    <dl class="kv">
                        <dt>Issue Date</dt><dd>{{ $invoice->issue_date?->appDate() ?? 'On issue' }}</dd>
                        <dt>Due Date</dt><dd>{{ $invoice->due_date?->appDate() ?? 'Chosen on issue' }}</dd>
                        @if ($invoice->notes)<dt>Note</dt><dd>{{ $invoice->notes }}</dd>@endif
                    </dl>
                </div>
            </section>
        </div>
    </div>

    @if ($invoice->isDraft() && $manage)
        @foreach ($invoice->lines as $line)
            <dialog class="modal" id="line-{{ $line->id }}" aria-labelledby="line-{{ $line->id }}-title">
                <form method="POST" action="{{ route('ops.billing.invoice.line.update', [$invoice, $line]) }}">
                    @csrf @method('PUT')
                    <div class="modal-header"><h3 id="line-{{ $line->id }}-title">Change Line</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
                    <div class="modal-body">
                        <p class="small mt-0">{{ $line->description }}</p>
                        <div class="grid grid-2">
                            <x-field name="quantity" label="Quantity" type="number" step="1" min="0" :value="rtrim(rtrim($line->quantity, '0'), '.')" :id="'q-'.$line->id" required hint="For example, the number of counties searched." />
                            <x-field name="unit_price" label="Unit Price" type="number" step="0.01" :value="$line->unit_price" :id="'p-'.$line->id" required />
                        </div>
                        <x-field name="reason" label="Reason" :id="'r-'.$line->id" required />
                    </div>
                    <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
                </form>
            </dialog>
        @endforeach
    @endif
    @if ($invoice->isDraft() && $manage && ! $invoice->isCredit())
        @php $issuing = old('_form') === 'issue-invoice'; @endphp
        <dialog class="modal" id="issue-invoice" aria-labelledby="issue-invoice-title" @if ($issuing && $errors->any()) data-open-on-load @endif>
            <form method="POST" action="{{ route('ops.billing.invoice.issue', $invoice) }}">
                @csrf
                <input type="hidden" name="_form" value="issue-invoice">
                <div class="modal-header"><h3 id="issue-invoice-title">{{ $reopened ? 'Issue Invoice '.$invoice->number.' Again' : 'Issue Invoice' }}</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
                <div class="modal-body stack">
                    <p class="small muted mt-0">{{ $reopened ? 'The client sees the corrected invoice in the Client Portal. Its number, invoice date and payments stay the same.' : 'The invoice gets its number and today as its invoice date. The client sees it in the Client Portal.' }}</p>
                    <x-field name="due_date" label="Due Date" id="issue-due-date" type="date" required :value="$issuing ? old('due_date') : $suggestedDue->toDateString()" />
                </div>
                <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary"><x-icon name="check" /> {{ $reopened ? 'Issue Again' : 'Issue Invoice' }}</button></div>
            </form>
        </dialog>
    @endif
    @if ($reopenable)
        @php $reopening = old('_form') === 'reopen-invoice'; @endphp
        <dialog class="modal" id="reopen-invoice" aria-labelledby="reopen-invoice-title" @if ($reopening && $errors->any()) data-open-on-load @endif>
            <form method="POST" action="{{ route('ops.billing.invoice.reopen', $invoice) }}">
                @csrf
                <input type="hidden" name="_form" value="reopen-invoice">
                <div class="modal-header"><h3 id="reopen-invoice-title">Edit Invoice {{ $invoice->number }}</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
                <div class="modal-body stack">
                    <p class="small muted mt-0">The invoice opens for editing: change lines, quantities, prices or adjustments, then issue it again. It keeps its number, invoice date and payments. The client cannot see it while you edit it.</p>
                    <x-field name="reason" label="Reason for the Change" id="reopen-reason" required maxlength="500" hint="For example: a search was missed." :value="$reopening ? old('reason') : ''" />
                </div>
                <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary"><x-icon name="pencil" /> Edit Invoice</button></div>
            </form>
        </dialog>
    @endif
    @if ($editable)
        @php $paidBefore = $invoice->payments->where('note', \App\Services\Billing::PAID_BEFORE_UPLOAD)->sum(fn ($p) => Money::cents($p->amount));
            $recorded = $invoice->payments->sum(fn ($p) => Money::cents($p->amount)) - $paidBefore; @endphp
        <dialog class="modal" id="edit-invoice" aria-labelledby="edit-invoice-title" @if ($editing && $errors->any()) data-open-on-load @endif>
            <form method="POST" action="{{ route('ops.billing.invoice.uploaded.update', $invoice) }}" enctype="multipart/form-data">
                @csrf @method('PUT')
                <input type="hidden" name="_form" value="edit-invoice">
                <div class="modal-header"><h3 id="edit-invoice-title">Edit Invoice {{ $invoice->number }}</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
                <div class="modal-body stack">
                    <p class="small muted mt-0">Correct a wrong file, number, amount or date. The client sees the corrected invoice right away. The earlier values and file stay in the activity history.@if ($recorded > 0) Payments recorded since the upload ({{ Money::format(Money::decimal($recorded)) }}) are kept.@endif</p>
                    <div class="grid grid-2">
                        <x-field name="number" label="Invoice Number" id="edit-number" required maxlength="30" :value="$editing ? old('number') : $invoice->number" />
                        <x-field name="issue_date" label="Invoice Date" id="edit-issue-date" type="date" required :value="$editing ? old('issue_date') : $invoice->issue_date?->toDateString()" />
                        <x-field name="total" label="Invoice Total" id="edit-total" type="number" step="0.01" min="0.01" required inputmode="decimal" :value="$editing ? old('total') : $invoice->total" />
                        <x-field name="balance" label="Balance Due" id="edit-balance" type="number" step="0.01" min="0" required inputmode="decimal" :value="$editing ? old('balance') : $invoice->balance()" />
                        <x-field name="due_date" label="Due Date" id="edit-due-date" type="date" required :value="$editing ? old('due_date') : $invoice->due_date?->toDateString()" />
                    </div>
                    <x-field name="pdf" label="Replace the PDF (Optional)" id="edit-pdf" type="file" accept=".pdf,application/pdf" hint="Leave empty to keep the current file. Up to 10 MB." />
                    <x-field name="notes" label="Notes (Optional)" id="edit-notes" type="textarea" rows="2" maxlength="2000" :value="$editing ? old('notes') : $invoice->notes" />
                    <x-field name="reason" label="Reason for the Change" id="edit-reason" required maxlength="500" hint="For example: attached the wrong PDF." :value="$editing ? old('reason') : ''" />
                </div>
                <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary"><x-icon name="check" /> Save Changes</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.ops>
