<?php

namespace Database\Seeders;

use App\Actions\Orders\TransitionOrderStatusAction;
use App\Enums\OrderStatus;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Models\Address;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Brand;
use App\Models\Category;
use App\Models\City;
use App\Models\Coupon;
use App\Models\Orders\Order;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Province;
use App\Models\Question;
use App\Models\Review;
use App\Models\ShippingMethod;
use App\Models\User;
use App\Notifications\OrderPaidNotification;
use App\Notifications\OrderPlacedNotification;
use App\Services\Catalog\ProductAggregateService;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database with realistic English portfolio & USD demo data.
     */
    public function run(): void
    {
        if (! in_array(app()->environment(), ['local', 'testing', 'e2e'], true)) {
            throw new \RuntimeException('DatabaseSeeder refused: Production environment detected. Use ProductionSeeder instead.');
        }

        // Users ----------------------------------------------------------
        User::factory()->admin()->create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
        ]);

        User::factory()->create([
            'name' => 'Alex Morgan',
            'email' => 'customer@example.com',
            'password' => Hash::make('password'),
            'role' => UserRole::Customer,
            'verified_phone' => '+15552345678',
            'phone_verified_at' => now(),
        ]);

        User::factory(8)->create();

        // Categories -----------------------------------------------------
        [$roots, $children] = $this->seedCategories();

        // Brands ---------------------------------------------------------
        $brands = $this->seedBrands();

        // Attributes -----------------------------------------------------
        $attributes = $this->seedAttributes();

        // Products -------------------------------------------------------
        $this->seedProducts($roots, $children, $brands, $attributes);

        // Geography, shipping, coupons & addresses -----------------------
        $this->seedProvincesAndCities();
        $this->seedShippingMethods();
        $this->seedCoupons($roots);
        $this->seedCheckoutData();

        // Orders across every status + notifications ---------------------
        $this->seedDemoOrders();

        // Moderation permissions + demo reviews & Q&A --------------------
        $this->call(ReviewPermissionsSeeder::class);
        $this->seedDemoReviewsAndQuestions();

        // Full admin permissions + demo staff ----------------------------
        $this->call(AdminPermissionsSeeder::class);
        $this->call(DemoStaffSeeder::class);

        // Blog categories, tags, and posts -------------------------------
        $this->call(BlogSeeder::class);

        // Refresh all product aggregates (prices, discounts, stock, ratings).
        app(ProductAggregateService::class)->refreshAll();
    }

    /**
     * A two-level category tree with roots and sub-categories.
     *
     * @return array{list<Category>, list<Category>}
     */
    private function seedCategories(): array
    {
        $categoryTree = [
            [
                'name' => 'Mobile & Tablets',
                'slug' => 'mobile-tablet',
                'description' => 'Flagship smartphones, tablets, e-readers, and everyday mobile accessories from top global brands.',
                'children' => [
                    [
                        'name' => 'Smartphones',
                        'slug' => 'mobile-tablet-1',
                        'description' => 'Latest 5G smartphones from Apple, Samsung, and Xiaomi with verified manufacturer warranties.',
                    ],
                    [
                        'name' => 'Tablets & E-Readers',
                        'slug' => 'mobile-tablet-2',
                        'description' => 'Lightweight tablets, stylus devices, and e-readers built for reading, sketching, and portable productivity.',
                    ],
                ],
            ],
            [
                'name' => 'Laptops & Computers',
                'slug' => 'laptop-computer',
                'description' => 'Engineering workstations, gaming rigs, ultrabooks, monitors, and precision desktop peripherals.',
                'children' => [
                    [
                        'name' => 'Laptops & Ultrabooks',
                        'slug' => 'laptop-computer-1',
                        'description' => 'Explore thin-and-light laptops, ThinkPads, MacBooks, and Pavilion systems for creators and teams.',
                    ],
                    [
                        'name' => 'PC Parts & Accessories',
                        'slug' => 'laptop-computer-2',
                        'description' => 'NVMe SSDs, mechanical keyboards, mice, external displays, and USB-C hubs.',
                    ],
                ],
            ],
            [
                'name' => 'Audio & Video',
                'slug' => 'audio-video',
                'description' => 'High-fidelity wireless headphones, portable Bluetooth speakers, 4K TVs, and home theater audio.',
                'children' => [
                    [
                        'name' => 'Headphones & Earbuds',
                        'slug' => 'audio-video-1',
                        'description' => 'Active noise-canceling headphones and compact true wireless earbuds for work and travel.',
                    ],
                    [
                        'name' => 'TVs & Home Audio',
                        'slug' => 'audio-video-2',
                        'description' => '4K smart TVs, soundbars, and room-filling wireless speakers for living rooms.',
                    ],
                ],
            ],
            [
                'name' => 'Home & Kitchen',
                'slug' => 'home-kitchen',
                'description' => 'Modern kitchen appliances, espresso makers, vacuums, and durable cookware essentials.',
                'children' => [
                    [
                        'name' => 'Home Appliances',
                        'slug' => 'home-kitchen-1',
                        'description' => 'Energy-efficient refrigerators, washers, cordless vacuums, and smart espresso machines.',
                    ],
                    [
                        'name' => 'Cookware & Kitchen Tools',
                        'slug' => 'home-kitchen-2',
                        'description' => 'High-power blenders, stainless cookware sets, and practical food prep tools.',
                    ],
                ],
            ],
            [
                'name' => 'Apparel & Footwear',
                'slug' => 'clothing-shoes',
                'description' => 'Everyday wardrobe staples, outerwear, athletic sneakers, leather dress shoes, and headwear.',
                'children' => [
                    [
                        'name' => "Men's & Women's Clothing",
                        'slug' => 'clothing-shoes-1',
                        'description' => 'Tailored denim, breathable button-downs, jackets, and comfortable daily layers.',
                    ],
                    [
                        'name' => 'Bags, Shoes & Sneakers',
                        'slug' => 'clothing-shoes-2',
                        'description' => 'Running trainers, cushioned lifestyle sneakers, classic leather oxfords, and caps.',
                    ],
                ],
            ],
            [
                'name' => 'Beauty & Personal Care',
                'slug' => 'beauty-health',
                'description' => 'Dermatologist-tested skincare, daily body washes, hair styling tools, cosmetics, and fragrances.',
                'children' => [
                    [
                        'name' => 'Skin & Hair Care',
                        'slug' => 'beauty-health-1',
                        'description' => 'Hydrating moisturizers, gentle body cleansers, and ionic hair dryers.',
                    ],
                    [
                        'name' => 'Cosmetics & Fragrances',
                        'slug' => 'beauty-health-2',
                        'description' => 'Long-wear lip colors and signature woody and citrus colognes.',
                    ],
                ],
            ],
            [
                'name' => 'Sports & Travel',
                'slug' => 'sports-travel',
                'description' => 'Home gym gear, stationary bikes, yoga mats, rugged backpacks, and hardshell travel luggage.',
                'children' => [
                    [
                        'name' => 'Fitness & Gym Equipment',
                        'slug' => 'sports-travel-1',
                        'description' => 'Cast-iron dumbbells, indoor cycling bikes, match-grade soccer balls, and yoga mats.',
                    ],
                    [
                        'name' => 'Travel & Camping Gear',
                        'slug' => 'sports-travel-2',
                        'description' => 'Spinner carry-on suitcases and weather-resistant hiking backpacks.',
                    ],
                ],
            ],
        ];

        $rootsCreated = [];
        $childrenCreated = [];

        foreach ($categoryTree as $i => $data) {
            $root = Category::factory()->create([
                'name' => $data['name'],
                'slug' => $data['slug'],
                'description' => $data['description'],
                'parent_id' => null,
                'is_active' => true,
                'sort_order' => $i,
            ]);
            $rootsCreated[] = $root;

            foreach ($data['children'] as $j => $childData) {
                $childrenCreated[] = Category::factory()->create([
                    'name' => $childData['name'],
                    'slug' => $childData['slug'],
                    'description' => $childData['description'],
                    'parent_id' => $root->id,
                    'is_active' => true,
                    'sort_order' => $j,
                ]);
            }
        }

        return [$rootsCreated, $childrenCreated];
    }

    /**
     * @return list<Brand>
     */
    private function seedBrands(): array
    {
        $names = [
            ['name' => 'NovaAudio', 'slug' => 'novaaudio'],
            ['name' => 'SummitGear', 'slug' => 'summitgear'],
            ['name' => 'PixelTech', 'slug' => 'pixeltech'],
            ['name' => 'LuminaHome', 'slug' => 'luminahome'],
            ['name' => 'AeroFit', 'slug' => 'aerofit'],
            ['name' => 'PureStyle', 'slug' => 'purestyle'],
            ['name' => 'Veloce', 'slug' => 'veloce'],
            ['name' => 'NordicCraft', 'slug' => 'nordiccraft'],
            ['name' => 'Horizon', 'slug' => 'horizon'],
            ['name' => 'ApexPro', 'slug' => 'apexpro'],
        ];

        $brands = [];
        foreach ($names as $i => $data) {
            $brands[] = Brand::factory()->create([
                'name' => $data['name'],
                'slug' => $data['slug'],
                'is_active' => true,
                'sort_order' => $i,
            ]);
        }

        return $brands;
    }

    /**
     * @return array{Attribute, Attribute, Attribute, Attribute, Attribute}
     */
    private function seedAttributes(): array
    {
        $color = Attribute::factory()->variant()->create([
            'name' => 'Color',
            'slug' => 'color',
            'is_filterable' => true,
            'filter_type' => 'color',
            'filter_sort_order' => 1,
            'sort_order' => 1,
        ]);

        $storage = Attribute::factory()->variant()->create([
            'name' => 'Storage',
            'slug' => 'storage',
            'is_filterable' => true,
            'filter_type' => 'checkbox',
            'filter_sort_order' => 2,
            'sort_order' => 2,
        ]);

        $size = Attribute::factory()->variant()->create([
            'name' => 'Size',
            'slug' => 'size',
            'is_filterable' => true,
            'filter_type' => 'checkbox',
            'filter_sort_order' => 3,
            'sort_order' => 3,
        ]);

        $memory = Attribute::factory()->variant()->create([
            'name' => 'Memory',
            'slug' => 'memory',
            'is_filterable' => true,
            'filter_type' => 'checkbox',
            'filter_sort_order' => 4,
            'sort_order' => 4,
        ]);

        $material = Attribute::factory()->descriptive()->create([
            'name' => 'Material',
            'slug' => 'material',
            'is_filterable' => true,
            'filter_type' => 'checkbox',
            'filter_sort_order' => 5,
            'sort_order' => 5,
        ]);

        $colorValues = [
            ['value' => 'Black', 'slug' => 'black', 'color_hex' => '#111111'],
            ['value' => 'White', 'slug' => 'white', 'color_hex' => '#FFFFFF'],
            ['value' => 'Gray', 'slug' => 'gray', 'color_hex' => '#808080'],
            ['value' => 'Blue', 'slug' => 'blue', 'color_hex' => '#2B6CB0'],
            ['value' => 'Red', 'slug' => 'red', 'color_hex' => '#C53030'],
            ['value' => 'Green', 'slug' => 'green', 'color_hex' => '#2F855A'],
        ];
        foreach ($colorValues as $i => $v) {
            AttributeValue::factory()->forAttribute($color)->create([...$v, 'sort_order' => $i]);
        }

        $storageValues = [
            ['value' => '128GB', 'slug' => '128gb'],
            ['value' => '256GB', 'slug' => '256gb'],
            ['value' => '512GB', 'slug' => '512gb'],
            ['value' => '1TB', 'slug' => '1tb'],
        ];
        foreach ($storageValues as $i => $v) {
            AttributeValue::factory()->forAttribute($storage)->create([...$v, 'sort_order' => $i]);
        }

        $sizeValues = [
            ['value' => 'S', 'slug' => 's'],
            ['value' => 'M', 'slug' => 'm'],
            ['value' => 'L', 'slug' => 'l'],
            ['value' => 'XL', 'slug' => 'xl'],
            ['value' => 'XXL', 'slug' => 'xxl'],
        ];
        foreach ($sizeValues as $i => $v) {
            AttributeValue::factory()->forAttribute($size)->create([...$v, 'sort_order' => $i]);
        }

        $memoryValues = [
            ['value' => '4GB', 'slug' => '4gb'],
            ['value' => '8GB', 'slug' => '8gb'],
            ['value' => '12GB', 'slug' => '12gb'],
            ['value' => '16GB', 'slug' => '16gb'],
        ];
        foreach ($memoryValues as $i => $v) {
            AttributeValue::factory()->forAttribute($memory)->create([...$v, 'sort_order' => $i]);
        }

        $materialValues = [
            ['value' => 'Cotton', 'slug' => 'cotton'],
            ['value' => 'Linen', 'slug' => 'linen'],
            ['value' => 'Leather', 'slug' => 'leather'],
            ['value' => 'Polyester', 'slug' => 'polyester'],
        ];
        foreach ($materialValues as $i => $v) {
            AttributeValue::factory()->forAttribute($material)->create([...$v, 'sort_order' => $i]);
        }

        return [$color, $storage, $size, $memory, $material];
    }

    /**
     * @param  list<Category>  $roots
     * @param  list<Category>  $children
     * @param  list<Brand>  $brands
     * @param  array{Attribute, Attribute, Attribute, Attribute, Attribute}  $attributes
     */
    private function seedProducts(array $roots, array $children, array $brands, array $attributes): void
    {
        [$color, $storage, $size, $memory, $material] = $attributes;

        $productNames = [
            'Samsung Galaxy S24', 'Apple iPhone 15', 'Xiaomi Redmi Note 13',
            'Lenovo ThinkPad Laptop', 'ASUS ZenBook Ultrabook', 'HP Pavilion Laptop',
            'Sony WH-1000XM5 Headphones', 'JBL Bluetooth Speaker', 'Apple Watch Series 9',
            'Samsung 55-Inch 4K Smart TV', 'LG UltraWide Monitor', 'Sony PlayStation 5 Console',
            'Nike Air Sneakers', 'Adidas Ultraboost Runners', 'Classic Leather Dress Shoes',
            'Classic Slim-Fit Denim Jeans', 'Tailored Cotton Oxford Shirt', 'Essential Trench Coat', 'Structured Baseball Cap',
            'LG Front-Load Washer', 'Samsung French Door Refrigerator', 'Philips Cordless Vacuum',
            'DeLonghi Espresso Maker', 'Moulinex High-Speed Blender', 'Philips Ionic Hair Dryer',
            'Hydrating Daily Moisturizer', 'Botanical Body Wash', 'Cedar & Citrus Men\'s Cologne', 'Velvet Matte Lipstick',
            'Alpine 45L Hiking Backpack', 'Hardshell Carry-On Suitcase', 'Pro Grip Yoga Mat',
            'Match-Grade Soccer Ball', '5kg Cast-Iron Dumbbell', 'Indoor Cycling Spin Bike',
        ];

        $created = 0;
        $perRoot = intdiv(80, count($roots));

        foreach ($roots as $rootIndex => $root) {
            $target = $rootIndex === count($roots) - 1 ? 80 - $created : $perRoot;

            for ($i = 0; $i < $target; $i++) {
                $name = $productNames[array_rand($productNames)].' '.($i + 1);
                $product = Product::factory()->active()->create([
                    'brand_id' => $brands[array_rand($brands)]->id,
                    'name' => $name,
                    'slug' => 'product-'.str_pad((string) ($created + 1), 4, '0', STR_PAD_LEFT),
                    'short_description' => "Reliable everyday performance and clean craftsmanship in the {$name}.",
                    'description' => "Full Product Details: {$name} is engineered for dependable daily performance, durability, and consistent value backed by NovaTech Store quality standards.",
                    'status' => ProductStatus::Active,
                    'is_featured' => fake()->boolean(15),
                    'rating_avg' => fake()->numberBetween(0, 50),
                    'rating_count' => fake()->numberBetween(0, 40),
                    'sales_count' => fake()->numberBetween(0, 500),
                ]);

                $product->categories()->attach($root->id);
                $childCandidates = array_filter($children, fn (Category $c): bool => $c->parent_id === $root->id);
                if ($childCandidates !== []) {
                    $product->categories()->attach($childCandidates[array_rand($childCandidates)]->id);
                }

                $axes = $this->pickAxes($attributes);
                $product->attributes()->attach(array_map(fn (Attribute $a): int => $a->id, $axes));

                $variantCount = fake()->numberBetween(1, 4);
                $usedSkus = [];

                for ($v = 0; $v < $variantCount; $v++) {
                    $price = fake()->numberBetween(1999, 149900);
                    $hasDiscount = fake()->boolean(35);
                    $comparePrice = $hasDiscount
                        ? $price + fake()->numberBetween(500, 15000)
                        : null;

                    $variant = ProductVariant::factory()->forProduct($product)->create([
                        'sku' => $this->uniqueSku($product, $v, $usedSkus),
                        'is_default' => $v === 0,
                        'is_active' => fake()->boolean(90),
                        'price_cents' => $price,
                        'compare_price_cents' => $comparePrice,
                    ]);

                    foreach ($axes as $axis) {
                        $value = $axis->values()->inRandomOrder()->first();
                        if ($value !== null) {
                            $variant->attributeValues()->attach($value->id);
                        }
                    }
                }

                ProductImage::factory()->create([
                    'product_id' => $product->id,
                    'path' => 'catalog/products/'.$product->id.'/'.Str::lower((string) Str::ulid()).'.jpg',
                    'alt_text' => $product->name,
                    'is_primary' => true,
                ]);

                if (fake()->boolean(60)) {
                    $matValue = $material->values()->inRandomOrder()->first();
                    if ($matValue !== null) {
                        $product->descriptiveValues()->attach($matValue->id);
                    }
                }

                $created++;
            }
        }

        Product::factory(3)->draft()->create(['brand_id' => $brands[0]->id]);
        Product::factory(2)->archived()->create(['brand_id' => $brands[1]->id]);
        Product::factory(2)->active()->create(['brand_id' => $brands[2]->id])->each(fn (Product $p) => $p->delete());
    }

    /**
     * @param  array{Attribute, Attribute, Attribute, Attribute, Attribute}  $attributes
     * @return list<Attribute>
     */
    private function pickAxes(array $attributes): array
    {
        [$color, $storage, $size, $memory] = $attributes;
        $pool = [$color, $storage, $size, $memory];
        shuffle($pool);

        return array_slice($pool, 0, fake()->numberBetween(1, 3));
    }

    /**
     * @param  list<string>  $used
     */
    private function uniqueSku(Product $product, int $index, array &$used): string
    {
        $base = strtoupper(Str::substr(Str::slug($product->name), 0, 3) ?: 'PRD');
        $candidate = sprintf('%s-%s-%02d', $base, $product->id, $index + 1);

        $n = 1;
        while (in_array($candidate, $used, true)) {
            $candidate = sprintf('%s-%s-%02d-%d', $base, $product->id, $index + 1, $n++);
        }

        $used[] = $candidate;

        return $candidate;
    }

    private function seedProvincesAndCities(): void
    {
        $provinces = json_decode(
            (string) file_get_contents(database_path('seeders/data/provinces.json')),
            true,
        );
        $citiesList = collect(json_decode(
            (string) file_get_contents(database_path('seeders/data/cities.json')),
            true,
        ))->keyBy('slug');

        foreach ($provinces as $data) {
            $province = Province::create($data);

            foreach (($citiesList->get($province->slug)['cities'] ?? []) as $cityName) {
                City::create([
                    'province_id' => $province->id,
                    'name' => $cityName,
                ]);
            }
        }
    }

    private function seedShippingMethods(): void
    {
        ShippingMethod::create([
            'code' => 'standard',
            'name' => 'Standard Shipping',
            'description' => 'Nationwide flat-rate delivery (free on orders over $75)',
            'base_cost' => 599,
            'free_over' => 7500,
            'estimated_days_min' => 3,
            'estimated_days_max' => 5,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        ShippingMethod::create([
            'code' => 'express',
            'name' => 'Express Air Shipping',
            'description' => 'Priority 1-2 day air delivery (free on orders over $150)',
            'base_cost' => 1499,
            'free_over' => 15000,
            'estimated_days_min' => 1,
            'estimated_days_max' => 2,
            'is_active' => true,
            'sort_order' => 2,
        ]);

        ShippingMethod::create([
            'code' => 'local-courier',
            'name' => 'Local Same-Day Courier',
            'description' => 'Same-day local courier delivery within California',
            'base_cost' => 999,
            'free_over' => null,
            'estimated_days_min' => 0,
            'estimated_days_max' => 1,
            'is_active' => true,
            'sort_order' => 3,
        ]);

        $california = Province::where('slug', 'california')->first();
        if ($california !== null) {
            ShippingMethod::where('code', 'local-courier')
                ->first()
                ?->provinces()->attach($california->id);
        }
    }

    private function seedCoupons(array $roots): void
    {
        Coupon::create([
            'code' => 'WELCOME10',
            'type' => 'percentage',
            'value' => 10,
            'min_order_amount' => 5000,
            'max_discount_amount' => 2500,
            'starts_at' => null,
            'expires_at' => null,
            'usage_limit' => 5,
            'usage_limit_per_user' => 1,
            'is_active' => true,
        ]);

        Coupon::create([
            'code' => 'SAVE20',
            'type' => 'fixed',
            'value' => 2000,
            'is_active' => true,
        ]);

        Coupon::create([
            'code' => 'EXPIRED',
            'type' => 'fixed',
            'value' => 500,
            'expires_at' => now()->subDay(),
            'is_active' => true,
        ]);

        Coupon::create([
            'code' => 'EXHAUSTED',
            'type' => 'fixed',
            'value' => 500,
            'usage_limit' => 0,
            'is_active' => true,
        ]);

        $mobile = Category::where('slug', 'mobile-tablet')->first();
        if ($mobile !== null) {
            Coupon::create([
                'code' => 'MOBILE20',
                'type' => 'percentage',
                'value' => 20,
                'is_active' => true,
            ])->categories()->attach($mobile->id);
        }
    }

    private function seedCheckoutData(): void
    {
        $customer = User::where('email', 'customer@example.com')->first()
            ?? User::where('role', 'customer')->first();

        if ($customer !== null) {
            $california = Province::where('slug', 'california')->first();
            $sfCity = City::where('province_id', $california?->id)->first();

            if ($california !== null && $sfCity !== null) {
                Address::create([
                    'user_id' => $customer->id,
                    'recipient_name' => 'Alex Morgan',
                    'recipient_phone' => '+15552345678',
                    'province_id' => $california->id,
                    'city_id' => $sfCity->id,
                    'address_line' => '548 Market Street, Suite 400',
                    'postal_code' => '94104',
                    'is_default' => true,
                ]);
            }
        }

        $variants = ProductVariant::inRandomOrder()->limit(3)->get();
        foreach ($variants as $i => $variant) {
            $variant->update(['stock' => $i === 0 ? 2 : 5]);
        }
    }

    private function seedDemoOrders(): void
    {
        $notificationsEnabled = config('shop.notifications.enabled');
        config(['shop.notifications.enabled' => false]);

        $customer = User::where('email', 'customer@example.com')->first()
            ?? User::where('role', 'customer')->first();
        if ($customer === null) {
            config(['shop.notifications.enabled' => $notificationsEnabled]);

            return;
        }

        $address = Address::with('province', 'city')->where('user_id', $customer->id)->first();
        $variants = ProductVariant::with('product.primaryImage')
            ->where('is_active', true)
            ->where('stock', '>', 0)
            ->inRandomOrder()
            ->limit(8)
            ->get();

        if ($address === null || $variants->isEmpty()) {
            config(['shop.notifications.enabled' => $notificationsEnabled]);

            return;
        }

        $transition = app(TransitionOrderStatusAction::class);

        $targets = [
            ['status' => OrderStatus::AwaitingPayment, 'expires' => true],
            ['status' => OrderStatus::Paid],
            ['status' => OrderStatus::Processing],
            ['status' => OrderStatus::Packed],
            ['status' => OrderStatus::Shipped, 'shipment' => true],
            ['status' => OrderStatus::Delivered, 'shipment' => true],
            ['status' => OrderStatus::Cancelled, 'reason' => 'user_cancelled'],
            ['status' => OrderStatus::Cancelled, 'reason' => 'expired'],
        ];

        foreach ($targets as $i => $target) {
            $variant = $variants->get($i % $variants->count());
            $quantity = 1;
            $subtotal = $variant->price_cents * $quantity;
            $grandTotal = $subtotal;

            $order = Order::create([
                'number' => Order::generateNumber(),
                'user_id' => $customer->id,
                'status' => OrderStatus::Pending,
                'currency' => 'USD',
                'subtotal' => $subtotal,
                'grand_total' => $grandTotal,
                'address_recipient_name' => $address->recipient_name,
                'address_recipient_phone' => $address->recipient_phone,
                'address_province' => $address->province->name,
                'address_city' => $address->city->name,
                'address_line' => $address->address_line,
                'address_postal_code' => $address->postal_code,
                'customer_name' => $customer->name,
                'customer_email' => $customer->email,
                'placed_at' => now()->subDays(rand(1, 30)),
                'expires_at' => ! empty($target['expires'])
                    ? now()->addMinutes(30)
                    : now()->subDays(1),
                'idempotency_key' => Str::uuid(),
                'request_hash' => hash('sha256', (string) Str::random(16)),
            ]);

            $order->items()->create([
                'product_id' => $variant->product_id,
                'variant_id' => $variant->id,
                'product_name' => $variant->product->name,
                'variant_label' => $variant->name,
                'sku' => $variant->sku,
                'image_path' => $variant->product->primaryImage?->path,
                'unit_price' => $variant->price_cents,
                'original_unit_price' => $variant->price_cents,
                'quantity' => $quantity,
                'line_subtotal' => $subtotal,
                'line_total' => $grandTotal,
            ]);

            if (! empty($target['expires']) && $target['status'] === OrderStatus::AwaitingPayment) {
                $transition->execute($order, OrderStatus::AwaitingPayment, 'order_placed', 'user', $customer->id);

                continue;
            }

            $transition->execute($order, OrderStatus::AwaitingPayment, 'order_placed', 'user', $customer->id);

            if (in_array($target['status'], [OrderStatus::Paid, OrderStatus::Processing, OrderStatus::Packed, OrderStatus::Shipped, OrderStatus::Delivered], true)) {
                $transition->execute($order, OrderStatus::Paid, 'paid', 'system');
            }
            if (in_array($target['status'], [OrderStatus::Processing, OrderStatus::Packed, OrderStatus::Shipped, OrderStatus::Delivered], true)) {
                $transition->execute($order, OrderStatus::Processing, 'admin_marked_processing', 'system');
            }
            if (in_array($target['status'], [OrderStatus::Packed, OrderStatus::Shipped, OrderStatus::Delivered], true)) {
                $transition->execute($order, OrderStatus::Packed, 'admin_packed', 'system');
            }
            if (in_array($target['status'], [OrderStatus::Shipped, OrderStatus::Delivered], true)) {
                $transition->execute($order, OrderStatus::Shipped, 'admin_shipped', 'system');
            }
            if ($target['status'] === OrderStatus::Delivered) {
                $transition->execute($order, OrderStatus::Delivered, 'carrier_delivered', 'system');
            }
            if ($target['status'] === OrderStatus::Cancelled) {
                $reason = $target['reason'] ?? 'user_cancelled';
                $transition->execute($order, OrderStatus::Cancelled, $reason, 'user', $customer->id);
            }

            if (! empty($target['shipment'])) {
                $order->shipment()->create([
                    'carrier' => 'UPS Ground',
                    'tracking_code' => '1Z999AA10123456'.$order->id,
                    'shipped_at' => now()->subDays(rand(2, 5)),
                    'delivered_at' => $target['status'] === OrderStatus::Delivered
                        ? now()->subDays(rand(0, 2))
                        : null,
                ]);
            }
        }

        $orders = $customer->orders()->latest()->limit(4)->get();
        foreach ($orders as $order) {
            $customer->notifications()->createMany([
                [
                    'id' => Str::uuid(),
                    'type' => OrderPlacedNotification::class,
                    'data' => [
                        'title' => 'Order Placed',
                        'body' => 'Your order #'.$order->number.' has been placed.',
                        'url' => '/orders/'.$order->number,
                        'order_number' => $order->number,
                    ],
                    'read_at' => rand(0, 1) ? now() : null,
                ],
                [
                    'id' => Str::uuid(),
                    'type' => OrderPaidNotification::class,
                    'data' => [
                        'title' => 'Payment Confirmed',
                        'body' => 'Payment for order #'.$order->number.' has been confirmed.',
                        'url' => '/orders/'.$order->number,
                        'order_number' => $order->number,
                    ],
                    'read_at' => rand(0, 1) ? now() : null,
                ],
            ]);
        }

        config(['shop.notifications.enabled' => $notificationsEnabled]);
    }

    private function seedDemoReviewsAndQuestions(): void
    {
        $customers = User::where('role', 'customer')->limit(4)->get();
        if ($customers->isEmpty()) {
            return;
        }

        $products = Product::where('status', 'active')->inRandomOrder()->limit(15)->get();
        if ($products->isEmpty()) {
            return;
        }

        $bodies = [
            'Build quality is outstanding and matches the product photos cleanly. Packaging arrived intact.',
            'Great value compared to competing options, and shipping arrived ahead of schedule.',
            'Worked fine overall, though the sizing runs slightly narrower than expected.',
            'Very satisfied with this purchase. Would definitely recommend to a friend.',
            'Solid performance for everyday use, though battery life could be slightly better.',
            'Exactly what I was looking for—fast setup and responsive controls right out of the box.',
            'Materials feel durable and thoughtfully finished.',
            'Smooth checkout experience and fast fulfillment. Will buy from NovaTech Store again.',
        ];

        $titles = [
            'Excellent', 'Great value', 'Solid build', 'Very happy', 'Recommended', 'Good choice', null, null,
        ];

        $questions = [
            'Is this item water-resistant for outdoor use?',
            'How long does the manufacturer warranty last?',
            'Are additional color variants expected in stock soon?',
            'What are the exact physical dimensions and weight?',
            'Is this model compatible with previous-generation accessories?',
            'When will more inventory be restocked?',
        ];

        $questionAnswers = [
            'Yes, it is rated for everyday splash and water resistance.',
            'It includes a full 18-month limited manufacturer warranty.',
            'Yes, Black, White, and Blue finishes are currently available.',
            'Exact measurements and weight are listed in the technical specs tab above.',
            'Yes, it maintains full backward compatibility with previous accessories.',
            'Current units are in stock and ship within 1 business day.',
        ];

        $i = 0;
        foreach ($products as $product) {
            $count = fake()->numberBetween(1, 3);
            for ($r = 0; $r < $count; $r++) {
                $user = $customers[$i++ % count($customers)];
                $rating = fake()->randomElement([5, 5, 5, 4, 4, 4, 3, 2, 1]);
                $status = $i % 7 === 0 ? 'pending' : ($i % 11 === 0 ? 'rejected' : 'approved');

                Review::create([
                    'product_id' => $product->id,
                    'user_id' => $user->id,
                    'order_id' => null,
                    'rating' => $rating,
                    'title' => fake()->randomElement($titles),
                    'body' => fake()->randomElement($bodies),
                    'status' => $status,
                    'is_verified_purchase' => fake()->boolean(70),
                    'moderated_at' => $status !== 'pending' ? now()->subDays(fake()->numberBetween(1, 20)) : null,
                    'approved_at' => $status === 'approved' ? now()->subDays(fake()->numberBetween(1, 20)) : null,
                ]);
            }

            if (fake()->boolean(60)) {
                $user = $customers[$i % count($customers)];
                $qText = fake()->randomElement($questions);
                $question = Question::create([
                    'product_id' => $product->id,
                    'user_id' => $user->id,
                    'body' => $qText,
                    'body_hash' => sha1($qText),
                    'status' => fake()->boolean(70) ? 'approved' : 'pending',
                    'answered_at' => fake()->boolean(60) ? now()->subDays(fake()->numberBetween(1, 10)) : null,
                ]);

                if ($question->answered_at !== null) {
                    $question->answers()->create([
                        'user_id' => User::where('role', UserRole::Support->value)->first()?->id ?? $customers[0]->id,
                        'body' => fake()->randomElement($questionAnswers),
                    ]);
                }
            }
        }
    }
}
