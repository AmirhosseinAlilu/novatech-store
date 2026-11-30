<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The descriptive half of the attribute model: specs that describe the product
 * without splitting it into variants — Material: Cotton, Origin: Iran.
 *
 * These deliberately do NOT live in variant_attribute_values. Keeping "what
 * makes this SKU unique" apart from "what describes this product" is the point
 * of the split; a variant should never carry a Material value, and a product
 * should never carry a Size value. Both directions are enforced in the Action.
 *
 * The values must belong to attributes whose type is `descriptive`; also
 * enforced in the Action, since a cross-table rule is not expressible as a
 * plain foreign key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_attribute_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('attribute_value_id')->constrained('attribute_values')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['product_id', 'attribute_value_id']);
            $table->index('attribute_value_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_attribute_values');
    }
};
