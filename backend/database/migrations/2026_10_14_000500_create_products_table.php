<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The merchandising parent: the thing a customer browses and reads about.
 *
 * There is deliberately no sku, no price, and no stock column here. ADR-004
 * makes the variant the sellable unit, so all three live on product_variants;
 * a price on products would be a second source of truth that could drift
 * (docs/architecture/commerce.md).
 *
 * `status` is a string backed by App\Enums\ProductStatus (draft / active /
 * archived), never a native MySQL ENUM. Public catalog queries constrain it to
 * `active`; draft and archived rows are invisible to the storefront.
 *
 * brand_id is ON DELETE SET NULL: deleting a brand must not delete its
 * products, and a brandless product still merchandises.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('short_description', 500)->nullable();
            $table->text('description')->nullable();
            $table->string('status', 20)->default('draft');
            $table->boolean('is_featured')->default(false);
            $table->timestamps();
            $table->softDeletes();

            // "the product list by category, brand, status" from
            // docs/architecture/database.md. The category half of that query is
            // served by category_product; these two cover brand and featured.
            $table->index(['status', 'is_featured']);
            $table->index(['status', 'brand_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
