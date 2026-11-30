<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductImage>
 */
class ProductImageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * A product-level image on the public disk. `path` is a server-generated
     * disk-relative key, never an absolute path or anything client-supplied —
     * the file itself is written elsewhere, so this row is only a pointer.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'variant_id' => null,
            'path' => 'catalog/products/'.fake()->unique()->uuid().'.png',
            'disk' => 'public',
            'alt_text' => fake()->sentence(4),
            'mime' => 'image/png',
            'width' => 1200,
            'height' => 1200,
            'size_bytes' => fake()->numberBetween(10_000, 500_000),
            'position' => 0,
            'is_primary' => false,
        ];
    }

    /**
     * Flag this as the product's primary listing image.
     */
    public function primary(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_primary' => true,
        ]);
    }

    /**
     * Make the image belong to a variant, inheriting the variant's product so
     * the two columns cannot disagree.
     */
    public function forVariant(ProductVariant $variant): static
    {
        return $this->state(fn (array $attributes) => [
            'variant_id' => $variant->id,
            'product_id' => $variant->product_id,
        ]);
    }

    /**
     * Put the image at an explicit gallery position. Only the test knows the
     * order it is asserting.
     */
    public function atPosition(int $position): static
    {
        return $this->state(fn (array $attributes) => [
            'position' => $position,
        ]);
    }
}
