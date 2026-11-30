<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Products belong to categories — many to many, because a product can sit in
 * more than one (a laptop is both "Laptops" and "Back to school"). A single
 * nullable products.category_id could not express that.
 *
 * The two foreign keys delete differently on purpose:
 *
 *   - product_id cascades. Once the product row is genuinely gone the link is
 *     meaningless. Product deletes are soft, so this only fires on a force
 *     delete.
 *   - category_id restricts. A category must not be hard-deleted out from
 *     under live products; an admin reparents or deactivates it first. This is
 *     the "do not silently destroy product trees" rule expressed in the schema.
 *
 * unique(product_id, category_id) both prevents duplicate links and serves as
 * the product_id index the foreign key needs; the (category_id, product_id)
 * index serves the public "products in this category" listing and the
 * category_id foreign key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('category_product', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['product_id', 'category_id']);
            $table->index(['category_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_product');
    }
};
