<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The allowed values of an attribute: Red / Blue for Color, S / M / L for Size.
 *
 * `value` is what a customer reads; `slug` is the stable identifier a filter
 * or URL can carry, so renaming a display value does not break a saved link.
 * Both are unique per attribute, and both uniques have attribute_id as their
 * leading column, which is what satisfies the foreign key's index demand —
 * there is deliberately no third, redundant index on attribute_id alone.
 *
 * attribute_id cascades: a value is meaningless without its attribute, and the
 * dictionary is configuration rather than history. The protection runs the
 * other way — the pivots that assign a value to a variant or a product use
 * ON DELETE RESTRICT, so a value still in use cannot be deleted from under it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attribute_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attribute_id')->constrained('attributes')->cascadeOnDelete();
            $table->string('value');
            $table->string('slug');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['attribute_id', 'value']);
            $table->unique(['attribute_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attribute_values');
    }
};
