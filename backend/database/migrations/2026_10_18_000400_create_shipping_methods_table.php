<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A shipping option — standard post, express, courier.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_methods', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('description')->nullable();
            $table->unsignedBigInteger('base_cost');
            $table->unsignedBigInteger('free_over')->nullable();
            $table->unsignedTinyInteger('estimated_days_min')->nullable();
            $table->unsignedTinyInteger('estimated_days_max')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('province_shipping_method', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipping_method_id')->constrained('shipping_methods')->cascadeOnDelete();
            $table->foreignId('province_id')->constrained('provinces')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['shipping_method_id', 'province_id'], 'shipping_method_province_unique');
            $table->index('province_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('province_shipping_method');
        Schema::dropIfExists('shipping_methods');
    }
};
