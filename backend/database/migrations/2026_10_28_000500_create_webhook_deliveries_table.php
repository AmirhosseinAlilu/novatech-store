<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('endpoint_id')->constrained('webhook_endpoints')->cascadeOnDelete();
            $table->char('event_id', 36);
            $table->string('event_type', 64);
            $table->json('payload');
            $table->string('status', 16)->default('pending'); // pending|retrying|delivered|failed|suppressed
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('locked_until')->nullable();
            $table->unsignedSmallInteger('last_http_status')->nullable();
            $table->unsignedInteger('last_duration_ms')->nullable();
            $table->string('last_error', 300)->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->string('origin', 10)->default('auto'); // auto|manual
            $table->timestamps();

            $table->index(['status', 'next_attempt_at']);
            $table->index(['endpoint_id', 'created_at']);
            $table->index('event_id');
            $table->index('locked_until');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
    }
};
