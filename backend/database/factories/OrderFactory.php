<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Models\Orders\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /** @var class-string<Order> */
    protected $model = Order::class;

    /**
     * A payable order — pending, inside its payment window. Every money
     * column is integer USD cents; snapshots preserve order-time values.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $subtotal = fake()->numberBetween(1500, 49900);

        return [
            'number' => Str::upper(Str::random(10)),
            'user_id' => User::factory(),
            'status' => OrderStatus::Pending,
            'currency' => 'USD',
            'subtotal' => $subtotal,
            'product_discount_total' => 0,
            'coupon_discount_total' => 0,
            'shipping_total' => 0,
            'tax_total' => 0,
            'grand_total' => $subtotal,
            'refunded_total' => 0,
            'address_recipient_name' => fake()->name(),
            'address_recipient_phone' => '+1555'.fake()->numerify('#######'),
            'address_province' => 'California',
            'address_city' => 'San Francisco',
            'address_line' => fake()->streetAddress(),
            'address_postal_code' => fake()->numerify('#####'),
            'customer_name' => fake()->name(),
            'customer_email' => fake()->safeEmail(),
            'expires_at' => now()->addMinutes(30),
            'placed_at' => now(),
            'delivered_at' => null,
            'idempotency_key' => (string) Str::uuid(),
            'request_hash' => hash('sha256', (string) Str::random(16)),
        ];
    }

    public function awaitingPayment(): static
    {
        return $this->state(fn () => ['status' => OrderStatus::AwaitingPayment]);
    }

    public function paid(): static
    {
        return $this->state(fn () => [
            'status' => OrderStatus::Paid,
            'paid_at' => now(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => [
            'status' => OrderStatus::Cancelled,
            'cancelled_at' => now(),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn () => [
            'status' => OrderStatus::AwaitingPayment,
            'expires_at' => now()->subMinute(),
        ]);
    }

    public function forUser(User $user): static
    {
        return $this->state(fn () => ['user_id' => $user->id]);
    }
}
