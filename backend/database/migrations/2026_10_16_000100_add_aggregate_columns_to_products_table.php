<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The listing's denormalised aggregate columns (Phase 5).
 *
 * Phase 4 derived min/max price per request with withMin/withMax over
 * product_variants — one subquery per product in the page's SELECT. That scales
 * with the page, not the catalogue, but it cannot be indexed, so a price sort
 * or a "what's the cheapest in this category" facet has to touch the variants
 * table every time. These columns are written once per variant change by
 * ProductAggregateService and read like any other column, which is what makes
 * (status, min_price_cents) an indexable ordering.
 *
 * What each one means, and who owns it:
 *
 *   min_price_cents         lowest price_cents across active variants,
 *                           preferring in-stock ones when inventory exists.
 *   max_price_cents         the matching ceiling for the range the card shows.
 *   compare_at_min_cents    lowest compare_price_cents across the same set —
 *                           the "was" figure next to min_price_cents.
 *   max_discount_percent    the biggest percentage any active variant offers.
 *   rating_avg              mean review score x10 (4.5 stars stored as 45) so it
 *                           stays an integer column like everything else money-
 *                           adjacent. Written by Phase 11's review sync; NULL
 *                           until then.
 *   rating_count            number of approved reviews. Phase 11's.
 *   sales_count             units sold across all time. Written by the order
 *                           pipeline; NULL until it lands.
 *   is_in_stock             at least one active variant is sellable now. NULL
 *                           until inventory exists, which the listing reads as
 *                           "unknown", not "out of stock".
 *   published_at            when the product first went live. Written by the
 *                           publish path once it exists; the seeder and
 *                           catalogue actions set it for products already
 *                           active. `newest` sorts on it, not created_at — an
 *                           admin can draft a product for weeks before release.
 *
 * The composite indexes are the exact orderings the listing's filter+sort pairs
 * ask for: status is always the leftmost column because every public query is
 * already constrained to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedBigInteger('min_price_cents')->nullable()->after('is_featured');
            $table->unsignedBigInteger('max_price_cents')->nullable()->after('min_price_cents');
            $table->unsignedBigInteger('compare_at_min_cents')->nullable()->after('max_price_cents');
            $table->unsignedTinyInteger('max_discount_percent')->nullable()->after('compare_at_min_cents');
            $table->unsignedSmallInteger('rating_avg')->nullable()->after('max_discount_percent');
            $table->unsignedInteger('rating_count')->nullable()->after('rating_avg');
            $table->unsignedBigInteger('sales_count')->nullable()->after('rating_count');
            $table->boolean('is_in_stock')->nullable()->after('sales_count');
            $table->timestamp('published_at')->nullable()->after('is_in_stock');

            $table->index(['status', 'min_price_cents'], 'products_status_min_price_index');
            $table->index(['status', 'published_at'], 'products_status_published_index');
            $table->index(['status', 'rating_avg'], 'products_status_rating_index');
            $table->index(['status', 'sales_count'], 'products_status_sales_index');
            $table->index(['status', 'max_discount_percent'], 'products_status_discount_index');
            $table->index(['status', 'is_in_stock'], 'products_status_stock_index');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_status_min_price_index');
            $table->dropIndex('products_status_published_index');
            $table->dropIndex('products_status_rating_index');
            $table->dropIndex('products_status_sales_index');
            $table->dropIndex('products_status_discount_index');
            $table->dropIndex('products_status_stock_index');

            $table->dropColumn([
                'min_price_cents',
                'max_price_cents',
                'compare_at_min_cents',
                'max_discount_percent',
                'rating_avg',
                'rating_count',
                'sales_count',
                'is_in_stock',
                'published_at',
            ]);
        });
    }
};
