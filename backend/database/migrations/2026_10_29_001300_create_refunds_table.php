<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->foreignId('return_request_id')->nullable()->unique()->constrained('return_requests')->nullOnDelete();
            $table->string('type', 32); // full, return, goodwill
            $table->unsignedBigInteger('amount');
            $table->string('status', 32)->default('pending'); // pending, manual_pending, succeeded, failed, cancelled
            $table->string('method', 32)->nullable(); // gateway, manual
            $table->string('gateway_reference', 100)->nullable();
            $table->string('external_reference', 64)->nullable();
            $table->string('reason_code', 64)->nullable();
            $table->text('note')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('failure_reason', 300)->nullable();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->unsignedBigInteger('completed_by')->nullable();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->timestamp('succeeded_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};
