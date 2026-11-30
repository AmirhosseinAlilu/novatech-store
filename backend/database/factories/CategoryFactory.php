<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * A root, active category. `sort_order` is 0 rather than random so ordering
     * is deterministic; a test that cares about position sets it with
     * atPosition() instead of depending on generated data.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'slug' => fake()->unique()->slug(),
            'parent_id' => null,
            'description' => 'Curated product selection, buying guides, and everyday essentials in this category.',
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    /**
     * A category hidden from the storefront.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    /**
     * A category nested beneath an existing one, so it is a child rather than
     * a new root.
     */
    public function childOf(Category $parent): static
    {
        return $this->state(fn (array $attributes) => [
            'parent_id' => $parent->id,
        ]);
    }

    /**
     * Put the category at an explicit sort position. Only the test knows the
     * order it is asserting, so it — not the generator — chooses the value.
     */
    public function atPosition(int $position): static
    {
        return $this->state(fn (array $attributes) => [
            'sort_order' => $position,
        ]);
    }
}
