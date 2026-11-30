<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The cart — one per user, created lazily.
 *
 * The cart is a container, not an order. It exists only when the user has
 * put something in it, so it is created on the first add rather than on
 * sign-up. `user_id` is unique and cascades: a user who is deleted takes
 * their cart with them, and the uniqueness is what makes "one active cart"
 * a constraint rather than a hope.
 *
 * `last_activity_at` is the prune job's clock — a cart whose owner has not
 * touched it in `prune_after_days` is deleted, because a guest who never
 * logs in should not cost a row forever.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('carts');
    }
};
