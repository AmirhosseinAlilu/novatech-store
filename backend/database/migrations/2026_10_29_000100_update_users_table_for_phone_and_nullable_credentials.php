<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // expand-contract: allow OTP-only users without email during initial registration
            $table->string('email')->nullable()->change();
            // expand-contract: allow OTP-only users without password during initial registration
            $table->string('password')->nullable()->change();
            $table->string('verified_phone', 16)->nullable()->unique()->after('password');
            $table->timestamp('phone_verified_at')->nullable()->after('verified_phone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['verified_phone']);
            $table->dropColumn(['verified_phone', 'phone_verified_at']);
            $table->string('email')->nullable(false)->change();
            $table->string('password')->nullable(false)->change();
        });
    }
};
