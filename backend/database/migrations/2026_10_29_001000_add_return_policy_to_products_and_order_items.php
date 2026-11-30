<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_returnable')->default(true)->after('status');
            $table->unsignedTinyInteger('return_window_days')->nullable()->after('is_returnable');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->boolean('returnable_snapshot')->default(true)->after('line_total');
            $table->unsignedTinyInteger('return_window_days_snapshot')->nullable()->after('returnable_snapshot');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['returnable_snapshot', 'return_window_days_snapshot']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['is_returnable', 'return_window_days']);
        });
    }
};
