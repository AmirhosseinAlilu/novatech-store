<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Dashboard index — orders and customers by time range.
 *
 * The summary and sales endpoints slice orders by `(status, paid_at)` for
 * revenue and `(status, placed_at)` for counts, and `new_customers` counts
 * users by `(created_at)`. Without these indexes MySQL scans every order/user
 * row and applies the WHERE filters per row — O(n) with a filter, instead of
 * an index seek — which is exactly the kind of query the db-optimizer skill
 * flags. The three indexes below mirror the three dominant access paths:
 *
 *   (status, paid_at)  → revenue, refunded, avg order value, sales buckets
 *   (status, placed_at)-> order counts per status bucket
 *   users(created_at)  → new_customers in range
 *
 * A single-column (created_at) on users also serves the customer-total count
 * without a full scan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            // Revenue: rows matching `status IN (...) AND paid_at BETWEEN ...`
            $table->index(['status', 'paid_at'], 'orders_status_paid_at_index');
            // Counts: rows matching `status = ? AND placed_at BETWEEN ...`
            $table->index(['status', 'placed_at'], 'orders_status_placed_at_index');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->index('created_at', 'users_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_status_paid_at_index');
            $table->dropIndex('orders_status_placed_at_index');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_created_at_index');
        });
    }
};
