<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            $table->string('purpose', 32); // otp, transactional, security, marketing, stock_alert
            $table->char('recipient_hash', 64);
            $table->string('recipient_masked', 32);
            $table->string('template', 64);
            $table->text('body')->nullable();
            $table->json('params_meta')->nullable();
            $table->string('dedupe_key', 128)->nullable()->unique();
            $table->string('status', 32); // queued, sent, failed, suppressed, skipped_disabled, skipped_budget, skipped_quiet_hours
            $table->string('provider', 32)->nullable();
            $table->string('provider_message_id', 64)->nullable();
            $table->unsignedTinyInteger('segments')->default(1);
            $table->unsignedInteger('cost')->nullable();
            $table->string('error', 300)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('available_at')->nullable(); // For rescheduling quiet hours
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            // High-throughput query indexes
            $table->index(['status', 'created_at']);
            $table->index(['purpose', 'created_at']);
            $table->index(['recipient_hash', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_messages');
    }
};
