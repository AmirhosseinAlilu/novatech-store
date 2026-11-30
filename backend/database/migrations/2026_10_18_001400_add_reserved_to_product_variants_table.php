<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The reserved-stock counter.
 *
 * `stock` is what the variant physically has; `reserved` is how much of it
 * is spoken for by unpaid orders. `available = stock − reserved` is the
 * answer to "can this be bought", and the CHECK guard says the invariant
 * can never go negative at the database level — the application enforces it
 * too, but a row-level guard is what a racing transaction cannot bypass.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->unsignedSmallInteger('reserved')->default(0)->after('stock');
        });

        DB::statement('ALTER TABLE product_variants ADD CONSTRAINT variants_stock_reserved_check CHECK (reserved <= stock)');
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropColumn('reserved');
        });
    }
};
