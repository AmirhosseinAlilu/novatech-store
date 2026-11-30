<?php

namespace Database\Factories;

use App\Models\BlogCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BlogCategory>
 */
final class BlogCategoryFactory extends Factory
{
    protected $model = BlogCategory::class;

    public function definition(): array
    {
        $name = 'Category ' . fake()->unique()->words(2, true);

        return [
            'name' => $name,
            'slug' => Str::slug($name) ?: ('cat-' . fake()->unique()->numberBetween(1000, 99999)),
            'description' => fake()->paragraph(),
            'sort_order' => fake()->numberBetween(0, 50),
            'is_active' => true,
            'meta_title' => $name,
            'meta_description' => fake()->sentence(),
        ];
    }
}
