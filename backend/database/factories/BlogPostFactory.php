<?php

namespace Database\Factories;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BlogPost>
 */
final class BlogPostFactory extends Factory
{
    protected $model = BlogPost::class;

    public function definition(): array
    {
        $title = 'Tech Guide ' . fake()->unique()->words(3, true);

        return [
            'author_id' => User::factory(),
            'category_id' => BlogCategory::factory(),
            'title' => $title,
            'slug' => Str::slug($title) ?: ('post-' . fake()->unique()->numberBetween(1000, 99999)),
            'excerpt' => fake()->paragraph(),
            'blocks' => [
                [
                    'type' => 'heading',
                    'data' => [
                        'id' => 'heading-intro',
                        'level' => 2,
                        'text' => 'Introduction',
                    ],
                ],
                [
                    'type' => 'paragraph',
                    'data' => [
                        'text' => fake()->paragraphs(2, true),
                    ],
                ],
            ],
            'featured_image_path' => 'blog/test-featured.webp',
            'featured_image_alt' => 'Article cover image',
            'status' => 'published',
            'published_at' => now()->subDay(),
            'reading_minutes' => 3,
            'meta_title' => $title,
            'meta_description' => fake()->sentence(),
            'og_image_path' => null,
            'comments_enabled' => true,
            'comments_count' => 0,
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => [
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]);
    }

    public function draft(): static
    {
        return $this->state(fn () => [
            'status' => 'draft',
            'published_at' => null,
        ]);
    }

    public function scheduled(): static
    {
        return $this->state(fn () => [
            'status' => 'published',
            'published_at' => now()->addDays(2),
        ]);
    }
}
