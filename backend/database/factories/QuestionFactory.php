<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\Question;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Question>
 */
class QuestionFactory extends Factory
{
    /** @var class-string<Question> */
    protected $model = Question::class;

    /**
     * A pending question — the moderation queue's raw material.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $body = 'Sample question about product specifications?';

        return [
            'product_id' => Product::factory()->active(),
            'user_id' => User::factory(),
            'body' => $body,
            'body_hash' => \App\Support\Text\UserTextSanitizer::hash($body),
            'status' => 'pending',
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => ['status' => 'pending']);
    }

    public function approved(): static
    {
        return $this->state(fn () => ['status' => 'approved']);
    }

    public function rejected(): static
    {
        return $this->state(fn () => ['status' => 'rejected']);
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
