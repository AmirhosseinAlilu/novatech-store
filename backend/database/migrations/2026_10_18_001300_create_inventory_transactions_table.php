<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The stock ledger — how a variant's count changed.
 *
 * `reserve` holds stock for an order, `release` gives it back on cancel or
 * expiry, `commit` turns the hold into a real sale, and `restock`/`adjustment`
 * are the admin's corrections. `order_item_id` ties the movement to its
 * order line so a double release or commit on the same line is impossible
 * — the unique index is the guard, not a hope.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->string('type', 20); // reserve | release | commit | restock | adjustment
            $table->integer('quantity');
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('order_item_id')->nullable();
            $table->unsignedSmallInteger('stock_before');
            $table->unsignedSmallInteger('stock_after');
            $table->unsignedSmallInteger('reserved_before');
            $table->unsignedSmallInteger('reserved_after');
            $table->timestamp('created_at');

            $table->unique(['order_item_id', 'type'], 'inventory_item_type_unique');
            $table->index(['variant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_transactions');
    }
};