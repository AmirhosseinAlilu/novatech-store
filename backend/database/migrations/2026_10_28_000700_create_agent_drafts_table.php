<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained('api_clients')->cascadeOnDelete();
            $table->string('type', 32); // answer, review_triage, product_faq, order_note
            $table->string('target_type', 32); // question, review, product, order
            $table->unsignedBigInteger('target_id');
            $table->json('content');
            $table->decimal('confidence', 3, 2)->default(1.00);
            $table->text('reasoning')->nullable();
            $table->string('status', 16)->default('pending'); // pending, approved, rejected
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->json('action_taken')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['target_type', 'target_id']);
            $table->index(['client_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_drafts');
    }
};
