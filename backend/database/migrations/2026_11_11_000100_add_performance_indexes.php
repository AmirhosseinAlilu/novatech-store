<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_images', function (Blueprint $table): void {
            $table->index(['product_id', 'is_primary', 'position'], 'idx_product_images_primary_perf');
        });

        Schema::table('categories', function (Blueprint $table): void {
            $table->index(['is_active', 'sort_order', 'name'], 'idx_categories_tree_perf');
        });

        Schema::table('brands', function (Blueprint $table): void {
            $table->index(['is_active', 'name'], 'idx_brands_active_name_perf');
        });

        Schema::table('product_variants', function (Blueprint $table): void {
            $table->index(['product_id', 'is_default'], 'idx_variants_default_perf');
        });
    }

    public function down(): void
    {
        Schema::table('product_images', function (Blueprint $table): void {
            $table->dropIndex('idx_product_images_primary_perf');
        });

        Schema::table('categories', function (Blueprint $table): void {
            $table->dropIndex('idx_categories_tree_perf');
        });

        Schema::table('brands', function (Blueprint $table): void {
            $table->dropIndex('idx_brands_active_name_perf');
        });

        Schema::table('product_variants', function (Blueprint $table): void {
            $table->dropIndex('idx_variants_default_perf');
        });
    }
};
