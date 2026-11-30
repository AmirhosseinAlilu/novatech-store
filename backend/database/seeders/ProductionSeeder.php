<?php

namespace Database\Seeders;

use App\Models\BlogPost;
use App\Models\City;
use App\Models\Province;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class ProductionSeeder extends Seeder
{
    /**
     * Run the production database seeders.
     * Strictly idempotent, zero demo data, zero demo credentials.
     */
    public function run(): void
    {
        // 1. Seed RBAC Permission dictionaries
        $this->call(AdminPermissionsSeeder::class);
        $this->call(ReviewPermissionsSeeder::class);

        // 2. Seed official US States and Cities idempotently
        $this->seedProvincesAndCities();

        // 3. Seed static institutional page stubs (unpublished drafts)
        $this->seedStaticPageStubs();
    }

    protected function seedProvincesAndCities(): void
    {
        $provincesFile = database_path('seeders/data/provinces.json');
        $citiesFile = database_path('seeders/data/cities.json');

        if (! File::exists($provincesFile) || ! File::exists($citiesFile)) {
            return;
        }

        $provinces = json_decode(File::get($provincesFile), true) ?? [];
        $citiesList = collect(json_decode(File::get($citiesFile), true) ?? [])->keyBy('slug');

        foreach ($provinces as $pData) {
            $province = Province::firstOrCreate(
                ['slug' => $pData['slug']],
                ['name' => $pData['name']]
            );

            $cityEntries = $citiesList->get($province->slug)['cities'] ?? [];
            foreach ($cityEntries as $cityName) {
                City::firstOrCreate(
                    [
                        'province_id' => $province->id,
                        'name' => $cityName,
                    ]
                );
            }
        }
    }

    protected function seedStaticPageStubs(): void
    {
        $pages = [
            [
                'slug' => 'terms',
                'title' => 'Terms of Service',
                'excerpt' => 'Terms and conditions governing site usage, orders, and customer accounts.',
            ],
            [
                'slug' => 'privacy',
                'title' => 'Privacy Policy',
                'excerpt' => 'How NovaTech Store collects, protects, and handles customer data.',
            ],
            [
                'slug' => 'returns',
                'title' => 'Return & Refund Policy',
                'excerpt' => 'Eligibility requirements, inspection timelines, and refund steps for returned items.',
            ],
            [
                'slug' => 'about',
                'title' => 'About Us',
                'excerpt' => 'Our mission, product curation standards, and customer commitment.',
            ],
            [
                'slug' => 'contact',
                'title' => 'Contact Us',
                'excerpt' => 'Customer support hours, headquarters address, and direct contact channels.',
            ],
        ];

        foreach ($pages as $p) {
            BlogPost::firstOrCreate(
                ['slug' => $p['slug']],
                [
                    'title' => $p['title'],
                    'excerpt' => $p['excerpt'],
                    'blocks' => [
                        [
                            'type' => 'paragraph',
                            'data' => [
                                'text' => 'This institutional page content is pending final publication by the store administration team.',
                            ],
                        ],
                    ],
                    'status' => 'draft',
                    'published_at' => null,
                    'reading_minutes' => 1,
                    'comments_enabled' => false,
                ]
            );
        }
    }
}
