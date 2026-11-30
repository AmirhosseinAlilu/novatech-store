<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * An order line — the product the order actually bought.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();

            // Snapshots — what the product looked like at order time.
            $table->string('product_name');
            $table->string('variant_label')->nullable();
            $table->json('attributes')->nullable();
            $table->string('sku');
            $table->string('image_path')->nullable();

            // Money — all integer rials.
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('original_unit_price');
            $table->unsignedSmallInteger('quantity');
            $table->unsignedBigInteger('line_subtotal');
            $table->unsignedBigInteger('line_discount')->default(0);
            $table->unsignedBigInteger('coupon_discount')->default(0);
            $table->unsignedBigInteger('tax_amount')->default(0);
            $table->unsignedBigInteger('line_total');
            $table->timestamps();

            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
