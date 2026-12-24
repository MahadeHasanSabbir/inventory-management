<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * What an online shop shows about products and categories, beyond what the
 * inventory itself needs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('slug', 160)->nullable()->after('company_id');
            // Listed in the online shop. Off by default: nothing goes public by itself.
            $table->boolean('is_online')->default(false)->after('is_active');
            $table->boolean('is_featured')->default(false)->after('is_online');
            // More pictures after image_path: a list of paths, in order.
            $table->json('gallery')->nullable()->after('image_path');
            // [{"name": {"en": ...}, "value": {"en": ...}}]
            $table->json('specifications')->nullable()->after('gallery');
            $table->json('meta_title')->nullable()->after('specifications');
            $table->json('meta_description')->nullable()->after('meta_title');
        });

        $this->fillSlugs();

        Schema::table('products', function (Blueprint $table) {
            $table->string('slug', 160)->nullable(false)->change();
            $table->unique(['company_id', 'slug']);
            $table->index(['company_id', 'is_online']);
        });

        // Addresses products had before, so old links keep working.
        Schema::create('product_slugs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 160);
            $table->timestamps();

            $table->unique(['company_id', 'slug']);
        });

        Schema::table('product_variants', function (Blueprint $table) {
            // The price before an offer, shown crossed out. Minor units, like price.
            $table->unsignedBigInteger('compare_at_price')->nullable()->after('price');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->string('image_path')->nullable()->after('is_active');
            // Null: as the parent category.
            $table->string('shop_layout', 10)->nullable()->after('image_path');
        });

        // The smaller WebP copies made of an uploaded picture.
        Schema::create('image_renditions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->json('widths');
            $table->timestamps();

            $table->unique(['company_id', 'path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('image_renditions');
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn(['image_path', 'shop_layout']));
        Schema::table('product_variants', fn (Blueprint $table) => $table->dropColumn('compare_at_price'));
        Schema::dropIfExists('product_slugs');
        Schema::table('products', function (Blueprint $table) {
            // MySQL needs an index for the foreign key when the composite ones go.
            $table->index('company_id');
            $table->dropUnique(['company_id', 'slug']);
            $table->dropIndex(['company_id', 'is_online']);
            $table->dropColumn(['slug', 'is_online', 'is_featured', 'gallery', 'specifications', 'meta_title', 'meta_description']);
        });
    }

    /**
     * Existing products get a slug from their English name, as new ones do.
     */
    private function fillSlugs(): void
    {
        $taken = [];

        foreach (DB::table('products')->orderBy('id')->select(['id', 'company_id', 'name'])->lazy() as $product) {
            $base = Str::limit(Str::slug((string) (json_decode($product->name, true)['en'] ?? '')), 120, '') ?: 'product-'.$product->id;
            $slug = isset($taken[$product->company_id][$base]) ? $base.'-'.$product->id : $base;
            $taken[$product->company_id][$slug] = true;

            DB::table('products')->where('id', $product->id)->update(['slug' => $slug]);
        }
    }
};
