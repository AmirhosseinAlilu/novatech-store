<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A payment attempt on an order.
 *
 * `reference` is the random token in the callback URL — a guessable URL
 * would let a stranger fake a payment callback, so the reference is 32
 * characters of entropy rather than a sequence.
 *
 * `gateway_reference` is the provider's own handle (the authority it
 * returns at initiate time) so the callback can find the payment again
 * without exposing our own ids.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('gateway', 50);
            $table->unsignedBigInteger('amount');
            $table->string('status', 20)->default('pending');
            $table->string('reference', 64)->unique();
            $table->string('gateway_reference')->nullable();
            $table->boolean('requires_refund')->default(false);
            $table->timestamp('initiated_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};