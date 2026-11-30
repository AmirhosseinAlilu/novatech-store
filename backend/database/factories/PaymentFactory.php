<?php

namespace Database\Factories;

use App\Enums\PaymentStatus;
use App\Models\Orders\Order;
use App\Models\Orders\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /** @var class-string<Payment> */
    protected $model = Payment::class;

    /**
     * A fresh pending attempt on the mock gateway.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'gateway' => 'mock',
            'amount' => fake()->numberBetween(100_000, 5_000_000),
            'refunded_total' => 0,
            'status' => PaymentStatus::Pending,
            'reference' => Str::random(32),
            'gateway_reference' => Str::random(24),
            'initiated_at' => now(),
        ];
    }

    public function successful(): static
    {
        return $this->state(fn () => [
            'status' => PaymentStatus::Successful,
            'paid_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn () => ['status' => PaymentStatus::Failed]);
    }

    public function forOrder(Order $order): static
    {
        return $this->state(fn () => [
            'order_id' => $order->id,
            'amount' => $order->grand_total,
        ]);
    }
}
