<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Forward idempotent schema upgrade converting legacy Iranian Rials (`*_rials`),
 * `IRR` currency defaults, and 10-char Iranian postal codes into international
 * USD integer cents (`*_cents`, `'USD'`, 20-char postal codes).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('product_variants', 'price_rials')) {
            Schema::table('product_variants', function (Blueprint $table) {
                // expand-contract: rename price_rials to price_cents alongside atomic backend USD deploy
                $table->renameColumn('price_rials', 'price_cents');
            });
        }

        if (Schema::hasColumn('product_variants', 'compare_price_rials')) {
            Schema::table('product_variants', function (Blueprint $table) {
                // expand-contract: rename compare_price_rials to compare_price_cents alongside atomic backend USD deploy
                $table->renameColumn('compare_price_rials', 'compare_price_cents');
            });
        }

        if (Schema::hasColumn('products', 'min_price_rials')) {
            Schema::table('products', function (Blueprint $table) {
                // expand-contract: rename min_price_rials to min_price_cents alongside atomic backend USD deploy
                $table->renameColumn('min_price_rials', 'min_price_cents');
            });
        }

        if (Schema::hasColumn('products', 'max_price_rials')) {
            Schema::table('products', function (Blueprint $table) {
                // expand-contract: rename max_price_rials to max_price_cents alongside atomic backend USD deploy
                $table->renameColumn('max_price_rials', 'max_price_cents');
            });
        }

        if (Schema::hasColumn('products', 'compare_at_min_rials')) {
            Schema::table('products', function (Blueprint $table) {
                // expand-contract: rename compare_at_min_rials to compare_at_min_cents alongside atomic backend USD deploy
                $table->renameColumn('compare_at_min_rials', 'compare_at_min_cents');
            });
        }

        if (Schema::hasTable('addresses')) {
            Schema::table('addresses', function (Blueprint $table) {
                // expand-contract: widen postal_code from 10 to 20 chars for international postal codes
                $table->string('postal_code', 20)->change();
            });
        }

        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                // expand-contract: switch default currency column default to USD and widen postal code snapshot
                $table->string('currency', 3)->default('USD')->change();
                // expand-contract: widen address_postal_code from 10 to 20 chars for international postal codes
                $table->string('address_postal_code', 20)->change();
            });

            DB::table('orders')->where('currency', 'IRR')->update(['currency' => 'USD']);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('product_variants', 'price_cents')) {
            Schema::table('product_variants', function (Blueprint $table) {
                $table->renameColumn('price_cents', 'price_rials');
            });
        }

        if (Schema::hasColumn('product_variants', 'compare_price_cents')) {
            Schema::table('product_variants', function (Blueprint $table) {
                $table->renameColumn('compare_price_cents', 'compare_price_rials');
            });
        }

        if (Schema::hasColumn('products', 'min_price_cents')) {
            Schema::table('products', function (Blueprint $table) {
                $table->renameColumn('min_price_cents', 'min_price_rials');
            });
        }

        if (Schema::hasColumn('products', 'max_price_cents')) {
            Schema::table('products', function (Blueprint $table) {
                $table->renameColumn('max_price_cents', 'max_price_rials');
            });
        }

        if (Schema::hasColumn('products', 'compare_at_min_cents')) {
            Schema::table('products', function (Blueprint $table) {
                $table->renameColumn('compare_at_min_cents', 'compare_at_min_rials');
            });
        }
    }
};
