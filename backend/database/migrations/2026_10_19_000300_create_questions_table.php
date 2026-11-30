<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A customer's question on a product — moderation-gated like reviews.
 *
 * `body_hash` is the sha1 of the NORMALIZED body so "the same question asked
 * twice" is a unique violation regardless of whitespace or case, not a
 * guess at similarity. `answered_at` is denormalized so the list's
 * `answered` filter never joins the answers table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            $table->text('body');
            $table->char('body_hash', 40);

            $table->string('status', 20)->default('pending'); // pending|approved|rejected
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable();
            $table->string('moderation_reason', 40)->nullable();
            $table->text('moderation_note')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'product_id', 'body_hash'], 'questions_user_product_hash_unique');
            $table->index(['product_id', 'status', 'created_at'], 'questions_product_status_created_idx');
            $table->index(['product_id', 'status', 'answered_at'], 'questions_product_status_answered_idx');
            $table->index(['user_id', 'created_at'], 'questions_user_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questions');
    }
};
