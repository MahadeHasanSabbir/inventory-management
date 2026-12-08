<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customers, sales orders, invoices, payments and returns.
 *
 * Like purchase orders, sales money is in the order's currency: unit prices
 * as decimals, totals in integer minor units, base_* in the company's base
 * currency at the order's exchange rate. Costs (COGS) are base currency.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('code', 30)->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('address')->nullable();
            $table->string('tax_number', 60)->nullable();
            $table->char('currency', 3);
            // Days from invoice to due date; null: due on receipt.
            $table->unsignedSmallInteger('payment_terms_days')->nullable();
            $table->text('note')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'name']);
            $table->index(['company_id', 'phone']);
        });

        Schema::create('sales_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            // Null for walk-in (POS) sales.
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            // Where the goods ship from; stock is reserved and issued here.
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('channel', 10)->default('manual');
            $table->string('status', 20)->default('draft');
            $table->string('payment_status', 20)->default('unpaid');
            $table->char('currency', 3);
            // Base-currency units per 1 unit of `currency`; fixed once confirmed.
            $table->decimal('exchange_rate', 20, 10)->default(1);
            $table->date('ordered_on');
            // The customer's purchase order number.
            $table->string('customer_reference', 60)->nullable();
            // The order's id in the shop it came from (API), and the key that makes creating it safe to retry.
            $table->string('external_ref', 100)->nullable();
            $table->string('idempotency_key', 100)->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->unsignedBigInteger('discount_total')->default(0);
            $table->unsignedBigInteger('tax_total')->default(0);
            $table->unsignedBigInteger('total')->default(0);
            $table->unsignedBigInteger('base_total')->default(0);
            // Credit for goods returned, and payments less refunds.
            $table->unsignedBigInteger('returned_total')->default(0);
            $table->unsignedBigInteger('paid_total')->default(0);
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('fulfilled_at')->nullable();
            $table->foreignId('fulfilled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'number']);
            $table->unique(['company_id', 'idempotency_key']);
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'payment_status']);
            $table->index(['company_id', 'ordered_on']);
            $table->index(['company_id', 'external_ref']);
        });

        Schema::create('sales_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            // A lot chosen by hand; otherwise batches are picked first-expiry-first-out.
            $table->foreignId('batch_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 3);
            $table->decimal('returned_quantity', 15, 3)->default(0);
            // Per unit, before discount and tax, in the order's currency.
            $table->decimal('unit_price', 20, 6);
            // Percentages, e.g. 10.0000.
            $table->decimal('discount_rate', 7, 4)->default(0);
            $table->decimal('tax_rate', 7, 4)->default(0);
            // Cost per unit in the base currency, taken when the goods ship (COGS).
            $table->decimal('unit_cost', 20, 6)->nullable();
            $table->timestamps();
        });

        // What shipped for each line: the lots it came from and the serials.
        Schema::create('sales_order_item_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('serial_number_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 3);
            $table->decimal('returned_quantity', 15, 3)->default(0);
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->foreignId('sales_order_id')->constrained()->restrictOnDelete();
            $table->date('issued_on');
            $table->date('due_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'number']);
            $table->unique('sales_order_id');
            $table->index(['company_id', 'due_on']);
        });

        Schema::create('sales_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->foreignId('sales_order_id')->constrained()->restrictOnDelete();
            // payment: money in · refund: money back to the customer.
            $table->string('kind', 10);
            $table->string('method', 20);
            // The order's currency.
            $table->char('currency', 3);
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('base_amount');
            $table->date('paid_on');
            // Card slip, bKash transaction id, cheque number...
            $table->string('reference', 100)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'paid_on']);
        });

        Schema::create('sales_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->foreignId('sales_order_id')->constrained()->restrictOnDelete();
            // Where restocked goods go back in.
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->date('returned_on');
            $table->text('note')->nullable();
            // The order's currency.
            $table->char('currency', 3);
            // Owed back to the customer, in the order's currency and the base currency.
            $table->unsignedBigInteger('credit_total')->default(0);
            $table->unsignedBigInteger('base_credit_total')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'number']);
        });

        Schema::create('sales_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 3);
            // true: back into stock · false: written off (damaged, not resellable).
            $table->boolean('restock');
            // Base-currency cost per unit, as it shipped.
            $table->decimal('unit_cost', 20, 6);
            // Minor units of the return's currency.
            $table->unsignedBigInteger('credit');
            $table->text('serials')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_return_items');
        Schema::dropIfExists('sales_returns');
        Schema::dropIfExists('sales_payments');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('sales_order_item_allocations');
        Schema::dropIfExists('sales_order_items');
        Schema::dropIfExists('sales_orders');
        Schema::dropIfExists('customers');
    }
};
