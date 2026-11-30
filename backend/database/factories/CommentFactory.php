<?php

namespace Database\Factories;

use App\Models\BlogPost;
use App\Models\Comment;
use App\Models\User;
use App\Support\Text\UserTextSanitizer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Comment>
 */
final class CommentFactory extends Factory
{
    protected $model = Comment::class;

    public function definition(): array
    {
        $body = fake()->paragraph();

        return [
            'blog_post_id' => BlogPost::factory(),
            'user_id' => User::factory(),
            'body' => $body,
            'body_hash' => UserTextSanitizer::hash($body),
            'status' => 'approved',
            'rejection_reason' => null,
            'moderated_by' => null,
            'moderated_at' => null,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => [
            'status' => 'pending',
            'rejection_reason' => null,
            'moderated_by' => null,
            'moderated_at' => null,
        ]);
    }

    public function rejected(string $reason = 'Inappropriate content'): static
    {
        return $this->state(fn () => [
            'status' => 'rejected',
            'rejection_reason' => $reason,
            'moderated_at' => now(),
        ]);
    }
}
