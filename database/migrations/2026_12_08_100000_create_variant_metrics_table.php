<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Demand forecasting: one row per stocked item and warehouse, rebuilt nightly
 * (and on demand) by App\Services\Forecasting\VariantMetricsRefresher.
 * Each warehouse is replenished from its own sales; draft orders deliver there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('variant_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            // Net units sold per day here (sales less returns) over the last 30 and 90 days.
            $table->decimal('velocity_30d', 15, 4)->default(0);
            $table->decimal('velocity_90d', 15, 4)->default(0);
            // As used for the suggestion: the average of the two.
            $table->decimal('velocity', 15, 4)->default(0);
            $table->decimal('available', 15, 3)->default(0);
            // Still to arrive here on draft and open purchase orders.
            $table->decimal('on_order', 15, 3)->default(0);
            // Days the available stock lasts at the current velocity; null when nothing sells.
            $table->decimal('days_of_cover', 10, 1)->nullable();
            $table->unsignedSmallInteger('lead_time_days')->default(0);
            $table->decimal('suggested_reorder_qty', 15, 3)->default(0);
            // Microseconds: each refresh deletes the rows it did not write (older than its own stamp).
            $table->timestamp('computed_at', 6);

            $table->unique(['company_id', 'product_variant_id', 'warehouse_id'], 'variant_metrics_item_warehouse_unique');
            $table->index(['company_id', 'suggested_reorder_qty']);
            $table->index(['company_id', 'computed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('variant_metrics');
    }
};
