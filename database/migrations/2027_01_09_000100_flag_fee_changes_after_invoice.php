<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Round 26: a third-party fee changed on a search that was already invoiced is flagged
 * "changed_after_invoice" so the difference appears under Billing > Changes After Invoice.
 * Flags existing invoiced searches whose fee differs from the fee billed. No table changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::update("update order_searches set billing_status = 'changed_after_invoice'
            where billing_status = 'invoiced'
            and coalesce(third_party_fee, 0) <> coalesce((select sum(l.amount) from invoice_lines l
                join invoices i on i.id = l.invoice_id
                where l.order_search_id = order_searches.id and l.kind = 'fee'
                and i.type = 'invoice' and i.status <> 'void' and i.deleted_at is null), 0)");
    }

    public function down(): void
    {
        DB::update("update order_searches set billing_status = 'invoiced' where billing_status = 'changed_after_invoice'");
    }
};
