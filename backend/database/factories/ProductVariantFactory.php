<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductVariant>
 */
class ProductVariantFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * One default, active variant with an integer USD cents price. `barcode`
     * and `name` are null because both are nullable and buy a test nothing:
     * barcode is unique, so a generated value would risk colliding with a real one.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'sku' => strtoupper(fake()->unique()->bothify('SKU-####-????')),
            'barcode' => null,
            'name' => null,
            'price_cents' => fake()->numberBetween(1999, 149900),
            'compare_price_cents' => null,
            'is_default' => true,
            'is_active' => true,
        ];
    }

    /**
     * A variant a customer cannot buy.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    /**
     * Hang the variant off an existing product rather than a generated one.
     */
    public function forProduct(Product $product): static
    {
        return $this->state(fn (array $attributes) => [
            'product_id' => $product->id,
        ]);
    }

    /**
     * Set an exact price in USD cents — integer only, never a float.
     */
    public function withPrice(int $cents): static
    {
        return $this->state(fn (array $attributes) => [
            'price_cents' => $cents,
        ]);
    }

    /**
     * A non-default sibling, so a product's default stays unambiguous among
     * several.
     */
    public function notDefault(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_default' => false,
        ]);
    }
}
