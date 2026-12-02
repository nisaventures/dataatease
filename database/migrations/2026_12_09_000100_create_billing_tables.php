<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Part 8 – Billing: invoices and credit notes, lines, payments, package prices. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->nullable()->unique();     // assigned when issued: INV-2026-0001 / CN-2026-0001
            $table->enum('type', ['invoice', 'credit_note'])->default('invoice');
            $table->foreignId('company_id')->constrained();
            $table->foreignId('credit_for_invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->enum('status', ['draft', 'issued', 'partially_paid', 'paid', 'void'])->default('draft');
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->date('issue_date')->nullable();
            $table->date('due_date')->nullable();
            $table->char('currency', 3)->default('USD');
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('tax', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('amount_paid', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('overdue_notified_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['company_id', 'status']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_search_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('kind', ['search', 'package', 'fee', 'adjustment', 'credit'])->default('search');
            $table->string('description');
            $table->decimal('quantity', 8, 2)->default(1);
            $table->decimal('unit_price', 10, 2)->default(0);
            $table->decimal('amount', 12, 2)->default(0);
            $table->boolean('is_rebill')->default(false);           // reopened work billed again (BL-10)
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained();
            $table->decimal('amount', 12, 2);
            $table->date('paid_on');
            $table->string('method', 20);                           // check, ach, wire, card, other
            $table->string('reference', 100)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('bundle_price', 10, 2)->nullable()->after('bundle_id');            // fixed package price at order time
            $table->string('bundle_billing_status', 30)->nullable()->after('bundle_price');
        });

        Schema::table('order_searches', function (Blueprint $table) {
            $table->boolean('in_package')->default(false)->after('quantity');                 // billed through the package price
        });
    }

    public function down(): void
    {
        Schema::table('order_searches', fn (Blueprint $t) => $t->dropColumn('in_package'));
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn(['bundle_price', 'bundle_billing_status']));
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
    }
};
