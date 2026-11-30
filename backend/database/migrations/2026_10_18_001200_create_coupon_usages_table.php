<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * One coupon usage — one order's claim on a code.
 *
 * A usage row is written when the order is placed and released when the
 * order is cancelled or expired — `released_at IS NULL` is what counts
 * toward the coupon's limits, not `created_at`, so a customer cannot hold
 * a code hostage forever without paying.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupon_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained('coupons')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->unsignedBigInteger('discount_amount');
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->unique('order_id');
            $table->index(['coupon_id', 'released_at']);
            $table->index(['coupon_id', 'user_id', 'released_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_usages');
    }
};