<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
{
    /** @var class-string<Review> */
    protected $model = Review::class;

    /**
     * A pending review — the default a moderator sees first.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory()->active(),
            'user_id' => User::factory(),
            'order_id' => null,
            'rating' => fake()->numberBetween(1, 5),
            'title' => fake()->randomElement(['Excellent', 'Good', 'Average', null]),
            'body' => 'Sample customer review meeting minimum length requirements.',
            'status' => 'pending',
            'is_verified_purchase' => false,
            'revision' => 1,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => ['status' => 'pending']);
    }

    public function approved(): static
    {
        return $this->state(fn () => ['status' => 'approved', 'approved_at' => now()]);
    }

    public function rejected(): static
    {
        return $this->state(fn () => ['status' => 'rejected']);
    }

    public function verified(): static
    {
        return $this->state(fn () => ['is_verified_purchase' => true]);
    }

    public function withRating(int $rating): static
    {
        return $this->state(fn () => ['rating' => $rating]);
    }

    public function forProduct(Product $product): static
    {
        return $this->state(fn () => ['product_id' => $product->id]);
    }

    public function byUser(User $user): static
    {
        return $this->state(fn () => ['user_id' => $user->id]);
    }
}
