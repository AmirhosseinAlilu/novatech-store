<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('delivered_at')->nullable()->after('cancelled_at');
            $table->unsignedBigInteger('refunded_total')->default(0)->after('grand_total');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('refunded_total')->default(0)->after('amount');
        });

        // Backfill orders.delivered_at from shipments.delivered_at where available
        DB::statement("
            UPDATE orders o
            JOIN shipments s ON s.order_id = o.id
            SET o.delivered_at = s.delivered_at
            WHERE o.status = 'delivered' AND s.delivered_at IS NOT NULL
        ");

        // Backfill remaining delivered orders from order_status_histories
        DB::statement("
            UPDATE orders o
            JOIN (
                SELECT order_id, MAX(created_at) as status_delivered_at
                FROM order_status_histories
                WHERE to_status = 'delivered'
                GROUP BY order_id
            ) h ON h.order_id = o.id
            SET o.delivered_at = h.status_delivered_at
            WHERE o.status = 'delivered' AND o.delivered_at IS NULL
        ");

        // Any remaining delivered order without history row gets its updated_at or now()
        DB::statement("
            UPDATE orders
            SET delivered_at = updated_at
            WHERE status = 'delivered' AND delivered_at IS NULL
        ");
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('refunded_total');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['delivered_at', 'refunded_total']);
        });
    }
};
