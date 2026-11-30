<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. In MySQL, make user_id nullable without breaking foreign key
        DB::statement('ALTER TABLE order_notes MODIFY user_id BIGINT UNSIGNED NULL');

        Schema::table('order_notes', function (Blueprint $table): void {
            $table->foreignId('client_id')->nullable()->after('user_id')->constrained('api_clients')->nullOnDelete();
            $table->string('author_name')->nullable()->after('client_id');
        });
    }

    public function down(): void
    {
        Schema::table('order_notes', function (Blueprint $table): void {
            $table->dropForeign(['client_id']);
            $table->dropColumn(['client_id', 'author_name']);
        });

        DB::statement('ALTER TABLE order_notes MODIFY user_id BIGINT UNSIGNED NOT NULL');
    }
};
