<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A coupon — a code that discounts the order.
 *
 * `type` is how the discount is figured: `percentage` off the eligible
 * lines' effective totals, or a `fixed` amount capped by them. `value` is
 * the percent or the rials. `max_discount_amount` is the percentage type's
 * own ceiling — a "10% off" coupon that would discount five million is not
 * a mistake, it is the cap working.
 *
 * `min_order_amount` is compared with the cart's effective subtotal after
 * product discounts, not the coupon's own basis — the threshold is about
 * what the customer would pay before the coupon, not what it saves.
 *
 * `starts_at`/`expires_at` are the window the code is usable in; outside
 * it is `coupon_expired`. `usage_limit` is how many times the code may be
 * used storewide; `usage_limit_per_user` is how many times one customer may
 * use it — both count while a usage is reserved but not yet paid.
 *
 * The pivots restrict what a coupon applies to: no rows in either means
 * every product, a product row means that product only, a category row
 * means that category and all of its descendants.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('type', 20);
            $table->unsignedBigInteger('value');
            $table->unsignedBigInteger('min_order_amount')->nullable();
            $table->unsignedBigInteger('max_discount_amount')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('usage_limit_per_user')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('coupon_product', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained('coupons')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['coupon_id', 'product_id']);
            $table->index('product_id');
        });

        Schema::create('coupon_category', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained('coupons')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['coupon_id', 'category_id']);
            $table->index('category_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_category');
        Schema::dropIfExists('coupon_product');
        Schema::dropIfExists('coupons');
    }
};
