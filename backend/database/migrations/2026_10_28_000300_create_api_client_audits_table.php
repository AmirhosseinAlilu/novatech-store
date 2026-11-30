<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_client_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained('api_clients')->cascadeOnDelete();
            $table->string('route');
            $table->string('method', 10);
            $table->unsignedSmallInteger('status');
            $table->string('ip_hash', 64);
            $table->string('request_id', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['client_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_client_audits');
    }
};
