<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * An order — what the customer committed to buy.
 *
 * `number` is the public identifier — random, non-sequential, never the
 * internal `id` — so an order's URL is not guessable. `status` is the
 * state machine's answer to "where is this order", and `expires_at` is the
 * countdown on `pending`/`awaiting_payment` so an unpaid order does not
 * hold stock forever.
 *
 * `subtotal` is Σ original prices, `product_discount_total` is the
 * catalogue's own savings, `coupon_discount_total` is the code's, and
 * `grand_total` is what the customer pays:
 *   subtotal − product_discount − coupon_discount + shipping + tax
 *
 * Snapshots are written, not referenced: the address, shipping method, and
 * customer details the order was placed under are the order's own copy —
 * an address edited later must not rewrite history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 16)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20);
            $table->string('currency', 3)->default('USD');

            // Money — all integer cents, never floats.
            $table->unsignedBigInteger('subtotal');
            $table->unsignedBigInteger('product_discount_total')->default(0);
            $table->unsignedBigInteger('coupon_discount_total')->default(0);
            $table->unsignedBigInteger('shipping_total')->default(0);
            $table->unsignedBigInteger('tax_total')->default(0);
            $table->unsignedBigInteger('grand_total');
            $table->string('coupon_code')->nullable();

            // Shipping snapshot — what the delivery looked like then.
            $table->string('shipping_method_code')->nullable();
            $table->string('shipping_method_name')->nullable();
            $table->unsignedBigInteger('shipping_cost')->default(0);

            // Address snapshot — where it went.
            $table->string('address_recipient_name');
            $table->string('address_recipient_phone');
            $table->string('address_province');
            $table->string('address_city');
            $table->text('address_line');
            $table->string('address_postal_code', 20);
            $table->string('address_plaque')->nullable();
            $table->string('address_unit')->nullable();

            // Customer snapshot — who it was for.
            $table->string('customer_name');
            $table->string('customer_email')->nullable();
            $table->string('customer_phone')->nullable();

            $table->text('customer_note')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('placed_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->string('idempotency_key');
            $table->string('request_hash');
            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key']);
            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
