<?php

namespace Database\Factories;

use App\Models\Orders\Order;
use App\Models\Orders\Shipment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shipment>
 */
class ShipmentFactory extends Factory
{
    /** @var class-string<Shipment> */
    protected $model = Shipment::class;

    /**
     * A shipment already handed to a carrier, in transit.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'carrier' => fake()->randomElement(['UPS', 'FedEx', 'USPS', 'DHL']),
            'tracking_code' => strtoupper(fake()->bothify('##??##??##')),
            'shipped_at' => now()->subDay(),
            'delivered_at' => null,
        ];
    }

    public function delivered(): static
    {
        return $this->state(fn () => ['delivered_at' => now()]);
    }

    public function notShippedYet(): static
    {
        return $this->state(fn () => [
            'shipped_at' => null,
            'delivered_at' => null,
        ]);
    }
}
