<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Which attributes a product varies along. A shirt that comes in several sizes
 * and colours declares Size and Color here; the concrete values live on each
 * variant (see variant_attribute_values).
 *
 * This table is what makes "one value per axis per variant" checkable at all:
 * without a declared axis list there is no way to say a variant has two
 * different Sizes, which is nonsense.
 *
 * attribute_id restricts rather than cascades — a dictionary attribute that a
 * product still varies along must be unlinked before it can be removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_attribute', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('attribute_id')->constrained('attributes')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['product_id', 'attribute_id']);
            $table->index('attribute_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_attribute');
    }
};
