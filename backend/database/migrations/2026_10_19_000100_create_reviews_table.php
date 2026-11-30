<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * A review — a customer's judgement of one product.
 *
 * One review per user per product (UNIQUE(user_id, product_id)): a reviewer
 * edits their one review rather than writing a second opinion. `order_id`
 * is the purchase evidence — nullable because `require_purchase` can be off,
 * and preserved on order deletion so the evidence survives a purge.
 *
 * `revision` bumps every time the author edits — a re-moderated review is a
 * different thing from the one first approved, and the notification dedupe
 * key leans on it to tell them apart.
 *
 * `moderation_reason` is a code, not free text — the customer sees the
 * Persian label, and `moderation_note` stays internal to the moderator.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();

            $table->unsignedTinyInteger('rating');
            $table->string('title', 120)->nullable();
            $table->text('body');

            $table->string('status', 20)->default('pending'); // pending|approved|rejected
            $table->boolean('is_verified_purchase')->default(false);
            $table->unsignedSmallInteger('revision')->default(1);

            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable();
            $table->string('moderation_reason', 40)->nullable();
            $table->text('moderation_note')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'product_id'], 'reviews_user_product_unique');
            $table->index(['product_id', 'status', 'created_at'], 'reviews_product_status_created_idx');
            $table->index(['product_id', 'status', 'rating'], 'reviews_product_status_rating_idx');
            $table->index(['status', 'created_at'], 'reviews_status_created_idx');
            $table->index(['user_id', 'created_at'], 'reviews_user_created_idx');
        });

        DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_rating_check CHECK (rating BETWEEN 1 AND 5)');
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
