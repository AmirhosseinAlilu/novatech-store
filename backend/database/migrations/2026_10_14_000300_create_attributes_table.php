<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The reusable attribute dictionary: Color, Size, Storage capacity, Material.
 *
 * `type` separates the two jobs an attribute can do, and the distinction is
 * the whole point of this table:
 *
 *   - variant      — the attribute defines what makes a SKU unique. A product
 *                    that varies by Color and Size declares both, and each
 *                    variant carries exactly one value of each.
 *   - descriptive  — the attribute describes the product as a whole and never
 *                    splits it into variants (e.g. Material: Cotton).
 *
 * It is stored as a string backed by App\Enums\AttributeType, never a native
 * MySQL ENUM, so adding a type is a code change with no migration
 * (see docs/architecture/backend.md).
 *
 * `is_filterable` is the admin's opt-in for the public listing: only a
 * whitelisted subset of attributes is exposed as a filter, rather than every
 * dictionary row the store ever created.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attributes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('type', 20)->default('variant');
            $table->string('unit', 32)->nullable();
            $table->boolean('is_filterable')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attributes');
    }
};
