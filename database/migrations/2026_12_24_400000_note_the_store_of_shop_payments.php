<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * With which SSLCommerz store a payment was opened, and whether that was only
 * a test; and when the store's password last changed, for the activity log
 * (which never holds the password itself).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_payments', function (Blueprint $table) {
            $table->string('store_id', 100)->nullable()->after('return_url');
            $table->boolean('is_sandbox')->default(false)->after('store_id');
        });

        Schema::table('storefronts', function (Blueprint $table) {
            $table->timestamp('sslcommerz_password_changed_at')->nullable()->after('sslcommerz_store_password');
        });
    }

    public function down(): void
    {
        Schema::table('shop_payments', fn (Blueprint $table) => $table->dropColumn(['store_id', 'is_sandbox']));
        Schema::table('storefronts', fn (Blueprint $table) => $table->dropColumn('sslcommerz_password_changed_at'));
    }
};
