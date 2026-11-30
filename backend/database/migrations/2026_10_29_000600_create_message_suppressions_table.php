<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_suppressions', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 16); // 'sms', 'email'
            $table->char('recipient_hash', 64);
            $table->string('reason', 32);  // 'unsubscribed', 'sms_stop', 'bounce', 'complaint', 'invalid_number', 'manual'
            $table->string('source', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['channel', 'recipient_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_suppressions');
    }
};
