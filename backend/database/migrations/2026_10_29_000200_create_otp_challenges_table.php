<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('otp_challenges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('purpose', 32); // 'auth', 'phone_new', 'phone_old'
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('phone_hash', 64);
            $table->string('phone_masked', 32);
            $table->char('code_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->char('ip_hash', 64);
            $table->timestamps();

            // Query indexes
            $table->index(['phone_hash', 'created_at']);
            $table->index(['ip_hash', 'created_at']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_challenges');
    }
};
