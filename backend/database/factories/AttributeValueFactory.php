<?php

namespace Database\Factories;

use App\Models\Attribute;
use App\Models\AttributeValue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttributeValue>
 */
class AttributeValueFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Creates its own attribute when none is supplied, so a value is never
     * orphaned by a missing parent. Use forAttribute() to hang several values
     * off a single attribute — Red and Blue under one Colour.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'attribute_id' => Attribute::factory(),
            'value' => fake()->unique()->word(),
            'slug' => fake()->unique()->slug(),
            'sort_order' => 0,
        ];
    }

    /**
     * Attach the value to an existing attribute rather than a generated one.
     */
    public function forAttribute(Attribute $attribute): static
    {
        return $this->state(fn (array $attributes) => [
            'attribute_id' => $attribute->id,
        ]);
    }
}
