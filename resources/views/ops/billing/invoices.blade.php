@php use App\Support\Money; @endphp
<x-layouts.ops title="Invoices">
    <div class="page-header">
        <div><h1>Billing</h1><p>Invoices and credit memos. Drafts can be edited; issued invoices are locked.</p></div>
        @can('billing.manage')<div class="page-actions"><button type="button" class="btn btn-primary" data-modal-open="upload-invoice"><x-icon name="upload" /> Upload Invoice</button></div>@endcan
    </div>
    @include('ops.billing._tabs')
    <div class="table-wrap">
        <form class="table-toolbar" method="GET" action="{{ route('ops.billing.invoices') }}" data-no-loading data-live-search="#invoices-results">
            <div class="segmented" role="group" aria-label="Status">
                @foreach ([null => 'All', 'draft' => 'Drafts', 'issued' => 'Issued', 'overdue' => 'Overdue', 'partially_paid' => 'Partially Paid', 'paid' => 'Paid'] as $key => $label)
                    <a href="{{ route('ops.billing.invoices', array_filter(['status' => $key, 'client' => request('client')])) }}" class="btn btn-sm" aria-pressed="{{ $status === ($key ?: null) ? 'true' : 'false' }}">{{ $label }}</a>
                @endforeach
            </div>
            <input type="hidden" name="status" value="{{ $status }}">
            <label class="sr-only" for="client">Client</label>
            <select id="client" name="client" class="select" data-autosubmit-select>
                <option value="">All clients</option>
                @foreach ($clients as $c)<option value="{{ $c->id }}" @selected((int) request('client') === $c->id)>{{ $c->name }}</option>@endforeach
            </select>
        </form>
        <div id="invoices-results" aria-live="polite">
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Number</th><th>Client</th><th>Period</th><th>Issued</th><th>Due</th><th class="text-right">Total</th><th class="text-right">Balance</th><th>Status</th></tr></thead>
                <tbody>
                @forelse ($invoices as $inv)
                    <tr>
                        <td class="cell-primary"><a href="{{ route('ops.billing.invoice', $inv) }}">{{ $inv->label() }}</a>@if ($inv->isCredit())<span class="cell-sub">Credit memo</span>@elseif ($inv->uploadedPdf)<span class="cell-sub">Uploaded PDF</span>@endif</td>
                        <td>{{ $inv->company->name }}</td>
                        <td class="nowrap small">{{ $inv->period_start?->appDate() }}{{ $inv->period_end ? ' – '.$inv->period_end->appDate() : '' }}</td>
                        <td class="nowrap">{{ $inv->issue_date?->appDate() ?? '—' }}</td>
                        <td class="nowrap {{ $inv->isOverdue() ? 'text-danger' : '' }}">{{ $inv->due_date?->appDate() ?? '—' }}</td>
                        <td class="text-right num">{{ Money::format($inv->total) }}</td>
                        <td class="text-right num">{{ $inv->isDraft() || $inv->isCredit() ? '—' : Money::format($inv->balance()) }}</td>
                        <td><x-invoice-status :invoice="$inv" /></td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="empty"><x-icon name="receipt" /><p>No invoices.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $invoices->links() }}
        </div>
    </div>

    @can('billing.manage')
        <dialog class="modal" id="upload-invoice" aria-labelledby="upload-invoice-title" @if ($errors->hasAny(['company_id', 'number', 'issue_date', 'due_date', 'total', 'balance', 'pdf'])) data-open-on-load @endif>
            <form method="POST" action="{{ route('ops.billing.invoices.upload') }}" enctype="multipart/form-data">
                @csrf
                <div class="modal-header"><h3 id="upload-invoice-title">Upload Invoice</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
                <div class="modal-body stack">
                    <p class="small muted mt-0">For an invoice prepared outside the system. The client sees it under Invoices right away and is notified; the balance and due date are tracked like any other invoice (overdue reminders, payments, dashboard).</p>
                    <x-field name="company_id" label="Client" type="select" required>
                        <option value="">Choose a client…</option>
                        @foreach ($clients as $c)<option value="{{ $c->id }}" @selected((int) old('company_id', request('client')) === $c->id)>{{ $c->name }}</option>@endforeach
                    </x-field>
                    <div class="grid grid-2">
                        <x-field name="number" label="Invoice Number" required maxlength="30" hint="As printed on the PDF." />
                        <x-field name="issue_date" label="Invoice Date" type="date" required :value="old('issue_date', today()->toDateString())" />
                        <x-field name="total" label="Invoice Total" type="number" step="0.01" min="0.01" required inputmode="decimal" />
                        <x-field name="balance" label="Balance Due" type="number" step="0.01" min="0" required inputmode="decimal" hint="Usually the same as the total." />
                        <x-field name="due_date" label="Due Date" type="date" required />
                    </div>
                    <x-field name="pdf" label="Invoice PDF" type="file" required accept=".pdf,application/pdf" hint="Up to 10 MB." />
                    <x-field name="notes" label="Notes (Optional)" type="textarea" rows="2" maxlength="2000" />
                </div>
                <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary"><x-icon name="upload" /> Upload Invoice</button></div>
            </form>
        </dialog>
    @endcan
</x-layouts.ops>
