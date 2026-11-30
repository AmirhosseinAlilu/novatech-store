<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The category tree, as an adjacency list: a category stores its parent and
 * nothing else about its position. docs/architecture/database.md asks for
 * exactly this shape (self-referencing parent_id, unique slug), and it is
 * enough for the depth a storefront actually uses.
 *
 * The self-referencing foreign key is ON DELETE SET NULL rather than CASCADE.
 * A hard-deleted parent promotes its children to roots instead of destroying
 * the subtree — the Phase 4 brief forbids cascade-deleting large product
 * trees. Ordinary deletes are soft, so this only fires on a force delete.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            // Listing a parent's children in display order is the hot read.
            // MySQL reuses this index for the parent_id foreign key.
            $table->index(['parent_id', 'sort_order']);
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
