<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automated_message_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('recipient_hash', 64);
            $table->string('message_type', 32); // abandoned_cart, stock_alert
            $table->unsignedBigInteger('reference_id'); // cart_id or product_id
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->index(['recipient_hash', 'message_type', 'sent_at']);
            $table->index(['message_type', 'reference_id', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automated_message_log');
    }
};
