<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A saved shipping address — the customer's own book.
 *
 * `is_default` marks the one the checkout preselects; only one row per user
 * may carry it, and the flag is moved in a transaction so two concurrent
 * "make default" calls cannot leave both set.
 *
 * Soft-deleted rows stay in the database for order history's sake — the
 * address a past order was shipped to must still exist to read.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('recipient_name');
            $table->string('recipient_phone');
            $table->foreignId('province_id')->constrained('provinces')->restrictOnDelete();
            $table->foreignId('city_id')->constrained('cities')->restrictOnDelete();
            $table->text('address_line');
            $table->string('postal_code', 20);
            $table->string('plaque')->nullable();
            $table->string('unit')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'is_default']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('addresses');
    }
};
