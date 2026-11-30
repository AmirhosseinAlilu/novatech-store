<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A cart line — one variant, one quantity.
 *
 * The pair (cart_id, variant_id) is unique so a customer cannot put the same
 * variant in twice; adding it again increments the quantity instead of
 * stacking a duplicate row.
 *
 * `price_at_add` is the price the variant had when the customer put it in —
 * informational only, never a total. The cart's real total is computed live
 * every time it is read, because a price can change between "added" and
 * "checked out", and the customer must see the current price, not a stale
 * one. The warning that a price moved comes from comparing this column to
 * the live price, not from storing a total.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->constrained('carts')->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->unsignedSmallInteger('quantity');
            $table->unsignedBigInteger('price_at_add')->nullable();
            $table->timestamps();

            $table->unique(['cart_id', 'variant_id']);
            $table->index('variant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_items');
    }
};
