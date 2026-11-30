<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A shipment on an order — the parcel the warehouse hands to a carrier.
 *
 * Phase 10 only reads this table: the customer-facing order detail shows
 * carrier + tracking code, and writes arrive with the admin fulfilment
 * tooling in Phase 12. It exists now so the read contract is stable and
 * the admin later writes to the same shape the customer reads.
 *
 * `carrier`/`tracking_code` are nullable because a shipment is created at
 * dispatch setup, before the courier assigns the tracking number — a row
 * with neither yet set is a shipment that is still being prepared.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('carrier')->nullable();
            $table->string('tracking_code')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};
