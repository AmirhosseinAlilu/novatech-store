<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('communication_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('channel', 16); // 'sms', 'email'
            $table->string('purpose', 32); // 'marketing', 'transactional', 'stock_alert'
            $table->string('status', 16);  // 'granted', 'revoked'
            $table->string('source', 32);  // 'checkout', 'registration', 'profile', 'unsubscribe_link', 'sms_stop', 'admin', 'system'
            $table->string('text_version', 32);
            $table->char('ip_hash', 64)->nullable();
            $table->char('ua_hash', 64)->nullable();
            $table->timestamp('created_at')->useCurrent(); // Append-only ledger; no updated_at

            $table->index(['user_id', 'channel', 'purpose']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('communication_consents');
    }
};
