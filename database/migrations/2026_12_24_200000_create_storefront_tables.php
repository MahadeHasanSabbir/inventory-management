<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Everything an online shop shows besides its catalog, managed in the panel:
 * its settings, banners, pages, delivery areas and coupons.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefronts', function (Blueprint $table) {
            $table->id();
            // One company, one shop.
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('is_open')->default(false);
            $table->string('name', 120);
            $table->json('tagline')->nullable();
            $table->json('notice')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('primary_color', 7);
            $table->string('accent_color', 7);
            $table->string('phone', 50)->nullable();
            $table->string('email')->nullable();
            $table->json('address')->nullable();
            $table->string('facebook_url')->nullable();
            $table->string('instagram_url')->nullable();
            $table->string('youtube_url')->nullable();
            $table->string('whatsapp', 20)->nullable();
            $table->string('ga4_id', 20)->nullable();
            $table->string('meta_pixel_id', 20)->nullable();
            // Where the shop runs, e.g. https://shop.example. Payments return only there.
            $table->string('url')->nullable();
            $table->boolean('cod_enabled')->default(true);
            $table->boolean('sslcommerz_enabled')->default(false);
            $table->boolean('sslcommerz_sandbox')->default(true);
            $table->string('sslcommerz_store_id')->nullable();
            $table->text('sslcommerz_store_password')->nullable(); // encrypted
            $table->timestamps();
        });

        Schema::create('shop_banners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->json('title');
            $table->json('text')->nullable();
            $table->json('button')->nullable();
            $table->string('image_path')->nullable();
            $table->string('link', 500)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });

        Schema::create('shop_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            $table->string('slug', 160);
            $table->json('title');
            $table->json('excerpt')->nullable();
            $table->json('body')->nullable(); // sanitised HTML
            $table->string('image_path')->nullable();
            $table->json('meta_title')->nullable();
            $table->json('meta_description')->nullable();
            // Null: a draft. In the future: published then.
            $table->timestamp('published_at')->nullable();
            $table->boolean('in_menu')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['company_id', 'slug']);
            $table->index(['company_id', 'published_at']);
        });

        Schema::create('delivery_zones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->json('name');
            // Base currency, minor units.
            $table->unsignedBigInteger('charge');
            $table->unsignedBigInteger('free_from')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('shop_coupons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('type', 20);
            $table->decimal('percent', 5, 2)->nullable();
            $table->unsignedBigInteger('minimum')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('max_uses_per_phone')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code']);
        });

        // One per order that used a coupon; gone when the order is cancelled.
        Schema::create('shop_coupon_uses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shop_coupon_id')->constrained()->restrictOnDelete();
            $table->foreignId('sales_order_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('phone', 20);
            $table->timestamps();

            $table->index(['shop_coupon_id', 'phone']);
        });
    }

    public function down(): void
    {
        foreach (['shop_coupon_uses', 'shop_coupons', 'delivery_zones', 'shop_pages', 'shop_banners', 'storefronts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
