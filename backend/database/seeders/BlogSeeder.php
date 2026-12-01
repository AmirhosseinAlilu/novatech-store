<?php

namespace Database\Seeders;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\BlogTag;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

final class BlogSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('role', 'admin')->first() ?? User::factory()->admin()->create();

        // 1. Categories
        $categories = [
            'buying-guides' => BlogCategory::firstOrCreate(
                ['slug' => 'buying-guides'],
                ['name' => 'Buying Guides', 'sort_order' => 1, 'is_active' => true]
            ),
            'reviews' => BlogCategory::firstOrCreate(
                ['slug' => 'reviews'],
                ['name' => 'In-Depth Reviews', 'sort_order' => 2, 'is_active' => true]
            ),
            'tech-news' => BlogCategory::firstOrCreate(
                ['slug' => 'tech-news'],
                ['name' => 'Tech & Trends', 'sort_order' => 3, 'is_active' => true]
            ),
        ];

        // 2. Tags
        $tags = [
            'mobile' => BlogTag::firstOrCreate(['slug' => 'mobile'], ['name' => 'Smartphones']),
            'laptop' => BlogTag::firstOrCreate(['slug' => 'laptop'], ['name' => 'Laptops']),
            'headphone' => BlogTag::firstOrCreate(['slug' => 'headphone'], ['name' => 'Headphones']),
            'guide' => BlogTag::firstOrCreate(['slug' => 'guide'], ['name' => 'Buying Guide']),
        ];

        // 3. Posts
        $posts = [
            [
                'slug' => 'smartphone-buying-guide-2026',
                'title' => 'Comprehensive Smartphone Buying Guide 2026',
                'excerpt' => 'Explore the best smartphones across every price tier—from reliable budget devices to flagship camera powerhouses—along with key buying criteria.',
                'category_id' => $categories['buying-guides']->id,
                'featured_image_path' => 'blog/smartphone-guide.jpg',
                'featured_image_alt' => 'Smartphone Buying Guide cover',
                'reading_minutes' => 6,
                'published_at' => Carbon::now()->subDays(2),
                'tag_keys' => ['mobile', 'guide'],
                'blocks' => [
                    [
                        'type' => 'heading',
                        'data' => [
                            'id' => 'heading-criteria',
                            'level' => 2,
                            'text' => 'Key Criteria When Choosing a Smartphone',
                        ],
                    ],
                    [
                        'type' => 'paragraph',
                        'data' => [
                            'text' => 'Picking the right smartphone starts with matching your daily workflow and budget against core hardware specs such as chipset efficiency, camera sensors, battery endurance, and OLED display brightness.',
                        ],
                    ],
                    [
                        'type' => 'heading',
                        'data' => [
                            'id' => 'heading-flagships',
                            'level' => 2,
                            'text' => 'Top Flagship Recommendations',
                        ],
                    ],
                    [
                        'type' => 'paragraph',
                        'data' => [
                            'text' => 'If peak performance, multi-year OS support, and pro-grade optics matter most, flagship devices with 120Hz LTPO panels and titanium or aluminum builds deliver the strongest long-term value.',
                        ],
                    ],
                    [
                        'type' => 'heading',
                        'data' => [
                            'id' => 'heading-conclusion',
                            'level' => 2,
                            'text' => 'Final Verdict',
                        ],
                    ],
                    [
                        'type' => 'paragraph',
                        'data' => [
                            'text' => 'Rank your top priorities before checking out: whether camera zoom, compact ergonomics, or all-day battery life leads your list, narrowing down to two models makes the decision effortless.',
                        ],
                    ],
                ],
            ],
            [
                'slug' => 'laptop-buying-guide',
                'title' => 'Developer & Designer Laptop Buying Guide',
                'excerpt' => 'A practical breakdown of CPU cores, unified memory, keyboard comfort, and color-accurate displays for engineers and creative professionals.',
                'category_id' => $categories['buying-guides']->id,
                'featured_image_path' => 'blog/laptop-guide.jpg',
                'featured_image_alt' => 'Developer laptop workstation guide',
                'reading_minutes' => 5,
                'published_at' => Carbon::now()->subDays(4),
                'tag_keys' => ['laptop', 'guide'],
                'blocks' => [
                    [
                        'type' => 'heading',
                        'data' => [
                            'id' => 'heading-ram-cpu',
                            'level' => 2,
                            'text' => 'Memory Capacity and Multi-Core Speed',
                        ],
                    ],
                    [
                        'type' => 'paragraph',
                        'data' => [
                            'text' => 'To run local IDEs, Docker containers, and design suites smoothly without thermal throttling, aim for at least 16GB of RAM paired with a modern multi-core processor and fast NVMe storage.',
                        ],
                    ],
                    [
                        'type' => 'heading',
                        'data' => [
                            'id' => 'heading-display',
                            'level' => 2,
                            'text' => 'Display Calibration & Ergonomics',
                        ],
                    ],
                    [
                        'type' => 'paragraph',
                        'data' => [
                            'text' => 'Long coding and editing sessions benefit tremendously from a matte or anti-reflective high-DPI panel with wide color coverage and crisp keyboard travel.',
                        ],
                    ],
                ],
            ],
            [
                'slug' => 'audio-guide',
                'title' => 'How to Choose the Best Wireless Headphones',
                'excerpt' => 'Comparing active noise cancellation, codec latency, battery longevity, and acoustic tuning across over-ear headphones and true wireless earbuds.',
                'category_id' => $categories['buying-guides']->id,
                'featured_image_path' => 'blog/audio-guide.jpg',
                'featured_image_alt' => 'Wireless headphones and studio audio guide',
                'reading_minutes' => 4,
                'published_at' => Carbon::now()->subDays(6),
                'tag_keys' => ['headphone', 'guide'],
                'blocks' => [
                    [
                        'type' => 'heading',
                        'data' => [
                            'id' => 'heading-anc',
                            'level' => 2,
                            'text' => 'Active Noise Cancellation (ANC)',
                        ],
                    ],
                    [
                        'type' => 'paragraph',
                        'data' => [
                            'text' => 'Modern hybrid ANC cancels low-frequency office hum and flight cabin noise so you can listen cleanly at safer, lower volumes.',
                        ],
                    ],
                ],
            ],
            [
                'slug' => 'samsung-s24-review',
                'title' => 'Samsung Galaxy S24 Ultra In-Depth Review',
                'excerpt' => 'Hands-on testing of Galaxy AI features, the 200MP quad telephoto system, flat anti-reflective OLED panel, and titanium frame.',
                'category_id' => $categories['reviews']->id,
                'featured_image_path' => 'blog/samsung-s24-review.jpg',
                'featured_image_alt' => 'Samsung Galaxy S24 Ultra review',
                'reading_minutes' => 7,
                'published_at' => Carbon::now()->subDays(8),
                'tag_keys' => ['mobile'],
                'blocks' => [
                    [
                        'type' => 'heading',
                        'data' => [
                            'id' => 'heading-body',
                            'level' => 2,
                            'text' => 'Titanium Chassis & Anti-Reflective Glass',
                        ],
                    ],
                    [
                        'type' => 'paragraph',
                        'data' => [
                            'text' => 'Combining a satin titanium frame with Gorilla Armor glass cuts outdoor glare dramatically and keeps the 6.8-inch flat canvas comfortable for S Pen notes.',
                        ],
                    ],
                ],
            ],
        ];

        foreach ($posts as $postData) {
            $tagKeys = $postData['tag_keys'];
            unset($postData['tag_keys']);

            $post = BlogPost::updateOrCreate(
                ['slug' => $postData['slug']],
                [
                    ...$postData,
                    'author_id' => $admin->id,
                    'status' => 'published',
                    'comments_enabled' => true,
                    'comments_count' => 0,
                    'meta_title' => $postData['title'],
                    'meta_description' => $postData['excerpt'],
                ]
            );

            $tagIds = collect($tagKeys)->map(fn ($k) => $tags[$k]->id)->all();
            $post->tags()->sync($tagIds);
        }
    }
}
