<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * An order's status trail — the audit log.
 *
 * Every status change writes one row here in the same transaction, so the
 * order's "what happened and when" is always answerable without log files.
 * `actor_type` distinguishes user, system (expiry, payment callback) and
 * admin actions so a disputed transition has a name attached.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('actor_type', 10); // user | system | admin
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('note')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at');

            $table->index(['order_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_histories');
    }
};