<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('return_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 32)->default('draft');
            $table->text('customer_note')->nullable();
            $table->text('admin_note')->nullable();
            $table->boolean('refund_shipping')->nullable();
            $table->text('shipping_override_reason')->nullable();
            $table->string('return_carrier', 64)->nullable();
            $table->string('return_tracking_code', 100)->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('inspected_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('rejection_reason_code', 64)->nullable();
            $table->text('cancel_reason')->nullable();
            $table->string('idempotency_key', 64)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key'], 'uniq_return_requests_user_idemp');
            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'created_at']);
            $table->index('order_id');
        });

        Schema::create('return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_request_id')->constrained('return_requests')->cascadeOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained('order_items')->nullOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->string('reason_code', 64);
            $table->string('condition', 64);
            $table->unsignedInteger('quantity_received')->nullable();
            $table->unsignedInteger('quantity_accepted')->nullable();
            $table->string('inspection_result', 32)->nullable();
            $table->string('restock_disposition', 32)->nullable();
            $table->unsignedBigInteger('gross_amount')->nullable();
            $table->unsignedBigInteger('deduction_amount')->default(0);
            $table->string('deduction_reason_code', 64)->nullable();
            $table->unsignedBigInteger('net_amount')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index('order_item_id');
        });

        Schema::create('return_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_request_id')->constrained('return_requests')->cascadeOnDelete();
            $table->foreignId('return_item_id')->nullable()->constrained('return_items')->nullOnDelete();
            $table->string('path', 255);
            $table->string('thumb_path', 255)->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index('return_request_id');
        });

        Schema::create('return_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_request_id')->constrained('return_requests')->cascadeOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->string('actor_type', 32); // customer, admin, system
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['return_request_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_status_histories');
        Schema::dropIfExists('return_images');
        Schema::dropIfExists('return_items');
        Schema::dropIfExists('return_requests');
    }
};
