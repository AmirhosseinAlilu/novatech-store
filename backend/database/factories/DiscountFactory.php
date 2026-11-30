<?php

namespace Database\Factories;

use App\Models\Discount;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Discount>
 */
class DiscountFactory extends Factory
{
    /**
     * A storewide percentage campaign with no code and no items — the neutral
     * baseline a test narrows down from.
     */
    public function definition(): array
    {
        return [
            'code' => 'TEST-'.strtoupper(Str::random(6)),
            'type' => Discount::TYPE_PERCENTAGE,
            'value' => fake()->numberBetween(5, 30),
            'min_order_amount' => null,
            'max_discount_amount' => null,
            'starts_at' => null,
            'expires_at' => null,
            'usage_limit' => null,
            'usage_count' => 0,
            'is_active' => true,
            'created_by' => null,
        ];
    }

    public function fixed(): static
    {
        return $this->state(fn () => ['type' => Discount::TYPE_FIXED]);
    }

    public function expired(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subDay()]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
