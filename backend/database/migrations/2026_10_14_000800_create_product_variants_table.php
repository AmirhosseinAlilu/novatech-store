<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The sellable unit. ADR-004: the SKU is the variant, and cart and order lines
 * will reference product_variants — never products.
 *
 * Prices are integer USD cents (ADR-005): unsignedBigInteger, never
 * DECIMAL or FLOAT. compare_price_cents is the "was" price and is validated to
 * be >= price_cents in the Form Request, because MySQL has no cheap way to say
 * that here.
 *
 * There is no stock, quantity, on_hand or reserved column. Inventory is its own
 * later entity (docs/architecture/database.md); products.stock or
 * variants.stock is explicitly not the inventory architecture.
 *
 * sku is unique across the table, including soft-deleted rows — a deleted SKU
 * stays reserved. That is the safer failure: reusing a SKU that a historical
 * order may still reference is worse than never reusing one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('sku', 100)->unique();
            $table->string('barcode', 64)->nullable()->unique();
            $table->string('name')->nullable();
            $table->unsignedBigInteger('price_cents');
            $table->unsignedBigInteger('compare_price_cents')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            // The product detail page asks for a product's purchasable variants.
            $table->index(['product_id', 'is_active']);
            $table->index('is_default');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variants');
    }
};
