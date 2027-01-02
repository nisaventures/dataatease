<x-layouts.ops title="Billing Details">
    <div class="page-header"><div><h1>Billing</h1><p>Your business details, numbering and payment terms, as printed on invoices.</p></div></div>
    @include('ops.billing._tabs')
    <form method="POST" action="{{ route('ops.billing.settings.save') }}" class="card">
        @csrf @method('PUT')
        <div class="card-body">
            <div class="grid grid-2">
                <x-field name="business_name" label="Business Name" :value="$profile['business_name']" required />
                <x-field name="tax_id" label="Tax ID (EIN)" :value="$profile['tax_id']" />
                <x-field name="email" label="Billing Email" type="email" :value="$profile['email']" />
                <x-field name="phone" label="Billing Phone" type="tel" :value="\App\Support\Phone::format($profile['phone'] ?? '')" />
            </div>
            <x-field name="address" label="Address (As Printed)" type="textarea" rows="3" :value="$profile['address']" />
            <div class="grid grid-4">
                <x-field name="invoice_prefix" label="Invoice Prefix" :value="$profile['invoice_prefix']" required hint="INV-2027-0001" />
                <x-field name="credit_prefix" label="Credit Memo Prefix" :value="$profile['credit_prefix']" required />
                <x-field name="payment_terms_days" label="Payment Terms (Days)" type="number" min="0" :value="$profile['payment_terms_days']" required hint="Suggests the due date when an invoice is issued. You choose the final date." />
                <x-field name="tax_rate" label="Default tax rate (%)" type="number" step="0.01" min="0" :value="$profile['tax_rate']" required hint="Usually 0 for screening services; check with your accountant." />
            </div>
            <x-field name="payment_instructions" label="How to Pay" type="textarea" rows="3" :value="$profile['payment_instructions']" hint="Bank or ACH details, check address. Printed on every invoice." />
            <x-field name="footer" label="Invoice Footer" :value="$profile['footer']" />
            <x-field name="reason" label="Reason for the Change" required />
        </div>
        <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><x-icon name="check" /> Save</button></div>
    </form>
</x-layouts.ops>
