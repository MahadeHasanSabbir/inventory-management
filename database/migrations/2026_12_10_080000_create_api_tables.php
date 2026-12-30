<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The e-commerce API: outbound webhooks, and what makes order creation safe to retry.
 *
 * API tokens use Sanctum's personal_access_tokens, owned by a Company.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            // SHA-256 of the request that used the idempotency key, so a key
            // reused with a different order is refused instead of replayed.
            $table->char('idempotency_hash', 64)->nullable()->after('idempotency_key');
        });

        Schema::create('webhook_endpoints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('url', 2048);
            $table->string('description', 160)->nullable();
            // Signing secret, encrypted at rest.
            $table->text('secret');
            // Event names the endpoint receives.
            $table->json('events');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_succeeded_at')->nullable();
            $table->timestamp('last_failed_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'is_active']);
        });

        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('webhook_endpoint_id')->constrained()->cascadeOnDelete();
            // Sent as the webhook id; the same on every attempt, so receivers can drop repeats.
            $table->uuid('uuid')->unique();
            $table->string('event', 50);
            $table->json('payload');
            // pending → succeeded | failed (after the last attempt)
            $table->string('status', 20)->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->text('response_body')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->index(['webhook_endpoint_id', 'created_at']);
            $table->index(['company_id', 'created_at']);
            $table->index('created_at'); // pruning, across companies
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('webhook_endpoints');

        Schema::table('sales_orders', function (Blueprint $table) {
            $table->dropColumn('idempotency_hash');
        });
    }
};
