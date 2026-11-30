<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('communication_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('channel', 16); // 'sms', 'email'
            $table->string('purpose', 32); // 'marketing', 'transactional', 'stock_alert'
            $table->boolean('granted')->default(false);
            $table->timestamp('updated_at')->useCurrent();

            $table->unique(['user_id', 'channel', 'purpose']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('communication_preferences');
    }
};
