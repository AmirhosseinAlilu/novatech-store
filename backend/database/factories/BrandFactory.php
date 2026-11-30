<?php

namespace Database\Factories;

use App\Models\Brand;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Brand>
 */
class BrandFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * An active brand with no logo and no website. Phase 4 ships no brand-logo
     * upload, so a fabricated logo_path would point at a file that does not
     * exist; null is the honest default.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'slug' => fake()->unique()->slug(),
            'description' => fake()->sentence(),
            'logo_path' => null,
            'website_url' => null,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    /**
     * A brand hidden from the storefront.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
