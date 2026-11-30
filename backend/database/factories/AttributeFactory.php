<?php

namespace Database\Factories;

use App\Enums\AttributeType;
use App\Models\Attribute;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attribute>
 *
 * Note for anyone editing this file: do NOT import
 * Illuminate\Database\Eloquent\Casts\Attribute. The simple class name collides
 * with the App\Models\Attribute this factory builds.
 */
class AttributeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * A variant attribute with no unit. That is what most of the dictionary is;
     * `unit` stays null until a descriptive attribute such as "Weight" needs
     * one.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->word(),
            'slug' => fake()->unique()->slug(),
            'type' => AttributeType::Variant,
            'unit' => null,
            'is_filterable' => false,
            'sort_order' => 0,
        ];
    }

    /**
     * An attribute that splits a product into SKUs.
     */
    public function variant(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => AttributeType::Variant,
        ]);
    }

    /**
     * An attribute that describes a product without splitting it. The unit is
     * cleared so a defaulted one cannot leak onto a spec like "Material".
     */
    public function descriptive(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => AttributeType::Descriptive,
            'unit' => null,
        ]);
    }

    /**
     * Expose the attribute as a storefront listing filter.
     */
    public function filterable(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_filterable' => true,
        ]);
    }
}
