<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The concrete attribute values that make one variant different from another:
 * this shirt, in Size M and Colour Red.
 *
 * A variant's identity is the SET of its values here. MySQL cannot express
 * "at most one value per attribute per variant" without a denormalised
 * attribute_id column, so that rule is enforced in the Action instead of in
 * the schema — see docs/decisions/ADR-011-catalog-attribute-model.md.
 *
 * The unique constraint needs an explicit short name: the generated one
 * (variant_attribute_values_product_variant_id_attribute_value_id_unique)
 * is 68 characters and MySQL caps index names at 64.
 *
 * attribute_value_id restricts: a value assigned to a live variant must be
 * unlinked before it can be removed from the dictionary.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('variant_attribute_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->foreignId('attribute_value_id')->constrained('attribute_values')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['product_variant_id', 'attribute_value_id'], 'variant_value_unique');
            $table->index('attribute_value_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('variant_attribute_values');
    }
};
