<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The stock column the cart needs.
 *
 * The cart's whole reason to exist is "can this be bought", and the answer
 * needs a number. `stock` is the available quantity the variant has —
 * seeded to 10, updated by the order pipeline in Phase 9 — not the real
 * warehouse count, which lives in a proper inventory entity when the
 * domain is big enough to need one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->unsignedSmallInteger('stock')->default(10)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropColumn('stock');
        });
    }
};
