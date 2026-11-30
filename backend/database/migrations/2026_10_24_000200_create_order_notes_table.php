<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin notes on an order — the internal margin the fulfilment team writes in.
 *
 * Deliberately user-facing-neutral: a note is not a status change and not a
 * message to the customer. It is what a packer, a support agent or a manager
 * writes so the next person who opens the order knows what happened off the
 * state machine.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->text('note');
            $table->timestamps();

            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_notes');
    }
};
