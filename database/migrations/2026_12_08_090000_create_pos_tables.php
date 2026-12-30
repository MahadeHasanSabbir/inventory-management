<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Point of sale: registers (tills), the sessions cashiers open and close on
 * them, and links from POS sales and payments to the session they were taken in.
 *
 * A POS sale is an ordinary sales order with channel = pos, sold in the
 * company's base currency; cash amounts are in integer minor units.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_registers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            // Where its sales take stock from.
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            // Printed at the bottom of receipts ("Thank you", return policy...).
            $table->text('receipt_footer')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });

        Schema::create('pos_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->foreignId('pos_register_id')->constrained()->restrictOnDelete();
            $table->char('currency', 3);
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('opened_at');
            // Cash in the drawer when opened; expected (opening + cash taken − cash paid out) and counted at closing.
            $table->unsignedBigInteger('opening_cash')->default(0);
            $table->unsignedBigInteger('expected_cash')->nullable();
            $table->unsignedBigInteger('counted_cash')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('closing_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'pos_register_id', 'closed_at']);
            $table->index(['company_id', 'opened_by', 'closed_at']);
        });

        Schema::table('sales_orders', function (Blueprint $table) {
            $table->foreignId('pos_session_id')->nullable()->after('channel')->constrained()->restrictOnDelete();
        });

        Schema::table('sales_payments', function (Blueprint $table) {
            // Taken at a till: counts towards that session's cash drawer.
            $table->foreignId('pos_session_id')->nullable()->after('sales_order_id')->constrained()->restrictOnDelete();
            // Cash handed over (change = tendered − amount), for the receipt.
            $table->unsignedBigInteger('tendered')->nullable()->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('sales_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pos_session_id');
            $table->dropColumn('tendered');
        });

        Schema::table('sales_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pos_session_id');
        });

        Schema::dropIfExists('pos_sessions');
        Schema::dropIfExists('pos_registers');
    }
};
