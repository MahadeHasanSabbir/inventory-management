<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Orders of the online shop: a sales order plus where it goes, how it gets
 * there, and its online payments.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storefronts', function (Blueprint $table) {
            // The unstocked item that delivery is charged with on orders; made with the first one.
            $table->foreignId('delivery_variant_id')->nullable()->after('url')->constrained('product_variants')->nullOnDelete();
        });

        Schema::create('sales_order_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_order_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('phone', 20);
            $table->string('email')->nullable();
            $table->string('address', 255);
            $table->string('area', 100);
            $table->string('city', 100);
            // The area's name when it was ordered.
            $table->json('zone');
            // The order line with the delivery charge. Null: free.
            $table->foreignId('sales_order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('coupon', 30)->nullable();
            $table->string('source', 10);
            $table->string('payment_method', 20);
            // Set while an order waits for its online payment; cancelled after this.
            $table->timestamp('payment_expires_at')->nullable()->index();
            $table->string('status', 20)->default('pending');
            $table->string('courier', 100)->nullable();
            $table->string('tracking_code', 100)->nullable();
            $table->string('tracking_url', 500)->nullable();
            $table->timestamp('packed_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->timestamp('changed_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'phone']);
            $table->index(['company_id', 'status']);
        });

        // One per visit to the payment page. An order can have several.
        Schema::create('shop_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_order_id')->constrained()->cascadeOnDelete();
            // Ours, at the gateway. Unique for everyone: the gateway's notices name nothing else.
            $table->string('transaction_id', 30)->unique();
            $table->string('status', 20);
            $table->char('currency', 3);
            $table->unsignedBigInteger('amount');
            $table->string('return_url', 500);
            $table->string('validation_id', 100)->nullable();
            $table->string('bank_transaction_id', 100)->nullable();
            $table->string('paid_with', 100)->nullable();
            $table->boolean('is_risky')->default(false);
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_payments');
        Schema::dropIfExists('sales_order_deliveries');

        Schema::table('storefronts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('delivery_variant_id');
        });
    }
};
