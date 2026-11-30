<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The staff switch — whether an account may act at all.
 *
 * Deactivation is the reversible way to cut access: the row stays (order
 * history, audit trails still have an actor), the Sanctum tokens are revoked
 * at the moment of deactivation, and the `active` middleware refuses what a
 * still-valid-looking session would otherwise allow. Default true so every
 * existing account keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('role')->index();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['is_active']);
            $table->dropColumn('is_active');
        });
    }
};
