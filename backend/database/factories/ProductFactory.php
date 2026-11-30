<?php

namespace Database\Factories;

use App\Enums\ProductStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Draft, brandless, unfeatured. Draft is the schema's own default and the
     * safe one: a factory product must never reach the storefront unless a test
     * publishes it with active(). brand_id stays null so no brand row is
     * created that a test did not ask for; forBrand() attaches one.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'brand_id' => null,
            'name' => fake()->words(3, true),
            'slug' => fake()->unique()->slug(),
            'short_description' => fake()->sentence(),
            'description' => fake()->paragraph(),
            'status' => ProductStatus::Draft,
            'is_returnable' => true,
            'return_window_days' => null,
            'is_featured' => false,
        ];
    }

    /**
     * Work in progress — never served by a public catalog endpoint.
     */
    public function draft(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ProductStatus::Draft,
        ]);
    }

    /**
     * Published — the only state the storefront may read.
     */
    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ProductStatus::Active,
        ]);
    }

    /**
     * Withdrawn but retained for history, unlike a draft that never shipped.
     */
    public function archived(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ProductStatus::Archived,
        ]);
    }

    /**
     * Eligible for a featured merchandising slot.
     */
    public function featured(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_featured' => true,
        ]);
    }

    /**
     * Attribute the product to an existing brand.
     */
    public function forBrand(Brand $brand): static
    {
        return $this->state(fn (array $attributes) => [
            'brand_id' => $brand->id,
        ]);
    }

    /**
     * Attach the product to a category through the category_product pivot. The
     * pivot is what a storefront listing filters on, so this is a real attach
     * rather than a column on the product.
     */
    public function inCategory(Category $category): static
    {
        return $this->hasAttached($category);
    }

    /**
     * Give the product its own variants. Every product has at least one, so a
     * single variant is the default rather than none.
     */
    public function withVariants(int $count = 1): static
    {
        return $this->has(ProductVariant::factory()->count($count), 'variants');
    }
}
