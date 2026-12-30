<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SaaS billing: one subscription per company, the invoices it is billed
 * and the payments against them. Plans live in config/plans.php.
 *
 * Platform tables (like companies): written by gateway webhooks with no
 * company context, so they are not tenant-scoped models.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            // A key of config('plans.plans').
            $table->string('plan', 30);
            $table->string('interval', 10)->default('month');
            $table->string('gateway', 20);
            $table->string('status', 20);
            $table->timestamp('trial_ends_at')->nullable();
            // The paid period; access lasts until its end (plus grace).
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('cancelled_at')->nullable();
            // A plan change that takes effect at the next renewal (SSLCommerz).
            $table->string('next_plan', 30)->nullable();
            $table->string('next_interval', 10)->nullable();
            $table->string('gateway_customer_id')->nullable();
            $table->string('gateway_subscription_id')->nullable()->unique();
            $table->timestamps();

            $table->index(['gateway', 'status', 'current_period_end']);
        });

        Schema::create('billing_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30)->unique();
            $table->string('plan', 30);
            $table->string('interval', 10);
            $table->char('currency', 3);
            // Minor units of the currency.
            $table->unsignedBigInteger('amount');
            $table->string('status', 10);
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
            $table->date('due_on')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('gateway', 20);
            // Stripe invoice id, or the SSLCommerz transaction id of the last payment attempt.
            $table->string('gateway_reference')->nullable();
            $table->timestamps();

            $table->unique(['gateway', 'gateway_reference']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('billing_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('billing_invoice_id')->constrained()->cascadeOnDelete();
            $table->string('gateway', 20);
            $table->char('currency', 3);
            $table->unsignedBigInteger('amount');
            // Stripe charge or payment intent, SSLCommerz bank transaction / validation id.
            $table->string('gateway_transaction_id');
            $table->json('payload')->nullable();
            $table->timestamp('paid_at');
            $table->timestamps();

            $table->unique(['gateway', 'gateway_transaction_id']);
        });

        // The monthly order count for plan limits: this month's orders of a company.
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->index(['company_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'created_at']);
        });
        Schema::dropIfExists('billing_payments');
        Schema::dropIfExists('billing_invoices');
        Schema::dropIfExists('subscriptions');
    }
};
