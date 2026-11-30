<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Models\Address;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Brand;
use App\Models\Category;
use App\Models\City;
use App\Models\Coupon;
use App\Models\Orders\Order;
use App\Models\Orders\OrderItem;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Province;
use App\Models\ShippingMethod;
use App\Models\User;
use App\Services\Catalog\ProductAggregateService;
use App\Support\Admin\AdminPermissions;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class E2ESeeder extends Seeder
{
    public function run(): void
    {
        $fixturePath = base_path('../frontend/e2e/fixtures/seed-data.json');
        if (! file_exists($fixturePath)) {
            $fixturePath = base_path('../e2e/fixtures/seed-data.json');
        }
        if (! file_exists($fixturePath)) {
            $fixturePath = base_path('database/seeders/data/seed-data.json');
        }

        $data = json_decode((string) file_get_contents($fixturePath), true);
        if (! is_array($data)) {
            throw new \RuntimeException("E2E fixture seed-data.json not found or invalid at {$fixturePath}");
        }

        $passwordHash = Hash::make('Password123!');

        // 1. Seed Permissions Dictionary
        $this->call(AdminPermissionsSeeder::class);

        // 2. Seed Users from Fixture
        $seededUsers = [];
        foreach ($data['users'] as $key => $u) {
            $role = match ($u['role']) {
                'admin' => UserRole::Admin,
                'support' => UserRole::Support,
                default => UserRole::Customer,
            };

            $user = User::updateOrCreate(
                ['email' => $u['email']],
                [
                    'name' => $u['name'],
                    'password' => $passwordHash,
                    'role' => $role,
                    'email_verified_at' => now(),
                    'is_active' => true,
                ]
            );

            if (! empty($u['staff_role'])) {
                $perms = AdminPermissions::rolePermissions($u['staff_role']);
                $permIds = Permission::whereIn('name', $perms)->pluck('id')->all();
                $user->permissions()->sync($permIds);
            }

            $seededUsers[$key] = $user;
        }

        // 3. Geography & Shipping
        $california = Province::firstOrCreate(['slug' => 'california'], ['name' => 'California']);
        $sfCity = City::firstOrCreate(['province_id' => $california->id, 'name' => 'San Francisco']);

        $newYork = Province::firstOrCreate(['slug' => 'new-york'], ['name' => 'New York']);
        City::firstOrCreate(['province_id' => $newYork->id, 'name' => 'New York']);

        foreach ($data['shipping'] as $ship) {
            ShippingMethod::updateOrCreate(
                ['code' => $ship['code']],
                [
                    'name' => $ship['name'],
                    'base_cost' => $ship['cost'],
                    'is_active' => $ship['is_active'] ?? true,
                    'estimated_days_min' => 1,
                    'estimated_days_max' => 3,
                ]
            );
        }

        // 4. Categories & Brands
        $seededCategories = [];
        foreach ($data['categories'] as $cat) {
            $seededCategories[$cat['slug']] = Category::firstOrCreate(
                ['slug' => $cat['slug']],
                ['name' => $cat['name'], 'description' => $cat['name'], 'is_active' => true]
            );
        }

        $seededBrands = [];
        foreach ($data['brands'] as $brand) {
            $seededBrands[$brand['slug']] = Brand::firstOrCreate(
                ['slug' => $brand['slug']],
                ['name' => $brand['name'], 'description' => $brand['name'], 'is_active' => true]
            );
        }

        // 5. Attributes (color & storage)
        $colorAttr = Attribute::firstOrCreate(
            ['slug' => 'color'],
            ['name' => 'Color', 'type' => 'variant', 'is_filterable' => true, 'filter_type' => 'color']
        );
        AttributeValue::firstOrCreate(
            ['attribute_id' => $colorAttr->id, 'slug' => 'black'],
            ['value' => 'Black', 'color_hex' => '#111111']
        );
        AttributeValue::firstOrCreate(
            ['attribute_id' => $colorAttr->id, 'slug' => 'white'],
            ['value' => 'White', 'color_hex' => '#FFFFFF']
        );

        $storageAttr = Attribute::firstOrCreate(
            ['slug' => 'storage'],
            ['name' => 'Storage', 'type' => 'variant', 'is_filterable' => true, 'filter_type' => 'checkbox']
        );
        AttributeValue::firstOrCreate(
            ['attribute_id' => $storageAttr->id, 'slug' => '256gb'],
            ['value' => '256GB']
        );
        AttributeValue::firstOrCreate(
            ['attribute_id' => $storageAttr->id, 'slug' => '512gb'],
            ['value' => '512GB']
        );

        // 6. Products & Variants from Fixture (USD cents)
        foreach ($data['products'] as $p) {
            $cat = $seededCategories[$p['category_slug']] ?? reset($seededCategories);
            $brand = $seededBrands[$p['brand_slug']] ?? reset($seededBrands);

            $prices = array_map(fn (array $v): int => (int) ($v['price_cents'] ?? 9900), $p['variants']);
            $minPrice = ! empty($prices) ? min($prices) : 9900;
            $maxPrice = ! empty($prices) ? max($prices) : 9900;

            $product = Product::updateOrCreate(
                ['slug' => $p['slug']],
                [
                    'name' => $p['name'],
                    'brand_id' => $brand->id,
                    'short_description' => 'Quick overview for ' . $p['name'],
                    'description' => 'Detailed technical overview and specifications for ' . $p['name'] . '.',
                    'status' => ProductStatus::Active,
                    'is_featured' => $p['is_featured'] ?? false,
                    'min_price_cents' => $minPrice,
                    'max_price_cents' => $maxPrice,
                ]
            );

            if (! $product->categories()->where('categories.id', $cat->id)->exists()) {
                $product->categories()->attach($cat->id);
            }

            foreach ($p['variants'] as $v) {
                ProductVariant::updateOrCreate(
                    ['sku' => $v['sku']],
                    [
                        'product_id' => $product->id,
                        'price_cents' => (int) ($v['price_cents'] ?? 9900),
                        'compare_price_cents' => isset($v['compare_price_cents']) ? (int) $v['compare_price_cents'] : null,
                        'stock' => $v['stock'],
                        'reserved' => 0,
                        'is_active' => true,
                    ]
                );
            }

            ProductImage::firstOrCreate(
                ['product_id' => $product->id, 'is_primary' => true],
                [
                    'path' => 'catalog/products/' . $product->id . '/main.jpg',
                    'alt_text' => $product->name,
                ]
            );
        }

        // 7. Coupons
        foreach ($data['coupons'] as $c) {
            $type = $c['type'] === 'percentage' ? Coupon::TYPE_PERCENTAGE : Coupon::TYPE_FIXED;
            $startsAt = null;
            $expiresAt = null;

            if (! empty($c['is_expired'])) {
                $startsAt = now()->subDays(10);
                $expiresAt = now()->subDay();
            }

            Coupon::updateOrCreate(
                ['code' => $c['code']],
                [
                    'type' => $type,
                    'value' => $c['value'],
                    'min_order_amount' => $c['min_order_amount'] ?? 0,
                    'max_discount_amount' => $c['type'] === 'percentage' ? 5000 : null,
                    'usage_limit' => $c['usage_limit'] ?? 100,
                    'starts_at' => $startsAt,
                    'expires_at' => $expiresAt,
                    'is_active' => $c['is_active'] ?? true,
                ]
            );
        }

        // 8. Addresses
        if (isset($seededUsers['customer'])) {
            Address::firstOrCreate(
                ['user_id' => $seededUsers['customer']->id, 'postal_code' => '94105'],
                [
                    'recipient_name' => 'Demo Customer',
                    'recipient_phone' => '+15552345678',
                    'province_id' => $california->id,
                    'city_id' => $sfCity->id,
                    'address_line' => '548 Market St, Suite 200',
                    'is_default' => true,
                ]
            );
        }

        if (isset($seededUsers['buyer1'])) {
            Address::firstOrCreate(
                ['user_id' => $seededUsers['buyer1']->id, 'postal_code' => '94107'],
                [
                    'recipient_name' => 'First Buyer',
                    'recipient_phone' => '+15559876543',
                    'province_id' => $california->id,
                    'city_id' => $sfCity->id,
                    'address_line' => '742 Evergreen Terrace, Apt 4B',
                    'is_default' => true,
                ]
            );
        }

        // 9. Past Delivered Order for buyer1 (Review Eligibility)
        if (isset($seededUsers['buyer1'])) {
            $targetVariant = ProductVariant::where('sku', 'S24-BLK-256')->first();
            $targetProduct = $targetVariant?->product;

            if ($targetVariant && $targetProduct) {
                $deliveredOrder = Order::updateOrCreate(
                    ['number' => $data['past_order']['number']],
                    [
                        'user_id' => $seededUsers['buyer1']->id,
                        'status' => OrderStatus::Delivered,
                        'currency' => 'USD',
                        'customer_name' => $seededUsers['buyer1']->name,
                        'customer_email' => $seededUsers['buyer1']->email,
                        'customer_phone' => '+15559876543',
                        'shipping_method_code' => 'std',
                        'shipping_method_name' => 'Standard Shipping',
                        'address_recipient_name' => 'First Buyer',
                        'address_recipient_phone' => '+15559876543',
                        'address_province' => 'California',
                        'address_city' => 'San Francisco',
                        'address_line' => '742 Evergreen Terrace, Apt 4B',
                        'address_postal_code' => '94107',
                        'subtotal' => 99900,
                        'shipping_total' => 599,
                        'product_discount_total' => 0,
                        'coupon_discount_total' => 0,
                        'grand_total' => 100499,
                        'placed_at' => now()->subDays(5),
                        'paid_at' => now()->subDays(5),
                        'idempotency_key' => (string) Str::uuid(),
                        'request_hash' => hash('sha256', 'e2e-seed-order'),
                    ]
                );

                OrderItem::updateOrCreate(
                    ['order_id' => $deliveredOrder->id, 'variant_id' => $targetVariant->id],
                    [
                        'product_id' => $targetProduct->id,
                        'product_name' => $targetProduct->name,
                        'sku' => $targetVariant->sku,
                        'unit_price' => 99900,
                        'original_unit_price' => 99900,
                        'quantity' => 1,
                        'line_subtotal' => 99900,
                        'line_total' => 99900,
                    ]
                );
            }
        }

        // 10. Blog Post
        $blogCat = BlogCategory::firstOrCreate(
            ['slug' => $data['blog']['category']['slug']],
            ['name' => $data['blog']['category']['name'], 'sort_order' => 1]
        );

        BlogPost::updateOrCreate(
            ['slug' => $data['blog']['post']['slug']],
            [
                'title' => $data['blog']['post']['title'],
                'category_id' => $blogCat->id,
                'author_id' => $seededUsers['admin']->id,
                'excerpt' => $data['blog']['post']['excerpt'],
                'blocks' => [
                    [
                        'type' => 'paragraph',
                        'data' => ['text' => 'Samsung Galaxy S24 Ultra stands out as one of the premier Android flagship phones of the year.'],
                    ],
                ],
                'status' => 'published',
                'published_at' => now()->subDay(),
            ]
        );

        // 11. Refresh All Product Aggregates
        app(ProductAggregateService::class)->refreshAll();
    }
}
