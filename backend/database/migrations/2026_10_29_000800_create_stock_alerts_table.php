<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->char('phone_hash', 64);
            $table->string('phone_masked', 32);
            $table->string('phone', 16)->nullable();
            $table->char('email_hash', 64)->nullable();
            $table->string('status', 16)->default('pending'); // pending, notified, cancelled, expired
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index(['product_id', 'status']);
            $table->index(['phone_hash', 'status']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_alerts');
    }
};
