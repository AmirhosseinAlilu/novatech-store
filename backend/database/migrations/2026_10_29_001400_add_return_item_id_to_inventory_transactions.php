<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('return_item_id')->nullable()->after('order_item_id');

            // Unique index prevents restocking the same return_item_id more than once
            $table->unique(['return_item_id', 'type'], 'uniq_inv_trans_return_item_type');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->dropUnique('uniq_inv_trans_return_item_type');
            $table->dropColumn('return_item_id');
        });
    }
};
