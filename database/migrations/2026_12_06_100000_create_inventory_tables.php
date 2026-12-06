<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock: where it is (warehouses, stock levels), what it is (batches, serial
 * numbers) and how it got there (the append-only movement ledger).
 *
 * Only App\Services\Inventory\StockService writes stock_levels,
 * stock_movements, stock_reservations and serial-number status (arch test).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('number_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('key', 40);
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['company_id', 'key']);
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('code', 16);
            $table->text('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(['company_id', 'code']);
        });

        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->string('lot_number', 64);
            $table->date('manufactured_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'product_variant_id', 'lot_number']);
            $table->index(['company_id', 'expires_on']);
        });

        Schema::create('serial_numbers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->string('serial', 128);
            $table->string('status', 20);
            // Where an in-stock serial is; null once sold, written off or in transit.
            $table->foreignId('warehouse_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'product_variant_id', 'serial']);
            $table->index(['company_id', 'serial']);
        });

        Schema::create('stock_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            // RESTRICT: MySQL forbids SET NULL / CASCADE on the base column of a stored generated column.
            $table->foreignId('batch_id')->nullable()->constrained()->restrictOnDelete();
            // NULLs never collide in a unique index, so the "no batch" row is keyed as 0.
            $table->unsignedBigInteger('batch_key')->storedAs('IFNULL(`batch_id`, 0)');
            $table->decimal('on_hand', 15, 3)->default(0);
            $table->decimal('reserved', 15, 3)->default(0);
            $table->decimal('available', 15, 3)->storedAs('`on_hand` - `reserved`');
            $table->timestamps();

            $table->unique(['company_id', 'product_variant_id', 'warehouse_id', 'batch_key'], 'stock_levels_unique');
            $table->index(['company_id', 'warehouse_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('serial_number_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 20);
            // Signed: positive in, negative out.
            $table->decimal('quantity', 15, 3);
            // Base-currency major units per unit, as for product_variants.avg_cost.
            $table->decimal('unit_cost', 20, 6);
            // On hand of the stock level (variant, warehouse, batch) after this movement.
            $table->decimal('balance_after', 15, 3);
            $table->nullableMorphs('reference');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['company_id', 'product_variant_id', 'created_at']);
            $table->index(['company_id', 'warehouse_id', 'created_at']);
            $table->index(['company_id', 'type', 'created_at']);
        });

        Schema::create('stock_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 3);
            $table->morphs('reference');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_reservations');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_levels');
        Schema::dropIfExists('serial_numbers');
        Schema::dropIfExists('batches');
        Schema::dropIfExists('warehouses');
        Schema::dropIfExists('number_sequences');
    }
};
