<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Discount campaigns — the promotional counterpart to coupons.
 *
 * A coupon is a code a customer types; a discount is a campaign applied
 * automatically to the products/categories it targets. Two tables:
 *
 *   discounts        — the campaign header (type, value, window, limits)
 *   discount_items   — the products/categories it applies to
 *
 * `code` is nullable: a campaign can be automatic (no code at all) or keyed
 * to a private code a manager hands out. `usage_count` is the consumed side
 * of `usage_limit`, incremented inside the same transaction that applies it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discounts', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 64)->nullable()->unique();
            $table->string('type', 20)->default('percentage'); // percentage|fixed
            $table->unsignedBigInteger('value');
            $table->unsignedBigInteger('min_order_amount')->nullable();
            $table->unsignedBigInteger('max_discount_amount')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('usage_count')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('discount_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('discount_id')->constrained('discounts')->cascadeOnDelete();
            $table->string('applicable_type', 60);   // \App\Models\Product | \App\Models\Category
            $table->unsignedBigInteger('applicable_id');
            $table->timestamps();

            $table->index(['applicable_type', 'applicable_id']);
            $table->unique(['discount_id', 'applicable_type', 'applicable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discount_items');
        Schema::dropIfExists('discounts');
    }
};
