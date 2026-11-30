<?php

namespace Database\Seeders;

use App\Enums\ProductStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Search\SearchOutboxService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

final class SearchFixtureSeeder extends Seeder
{
    public function run(): void
    {
        $this->command?->info('Seeding English search fixture catalog...');

        $brandsData = [
            ['name' => 'Samsung', 'slug' => 'samsung'],
            ['name' => 'Apple', 'slug' => 'apple'],
            ['name' => 'Xiaomi', 'slug' => 'xiaomi'],
            ['name' => 'ASUS', 'slug' => 'asus'],
            ['name' => 'Lenovo', 'slug' => 'lenovo'],
            ['name' => 'Sony', 'slug' => 'sony'],
            ['name' => 'Anker', 'slug' => 'anker'],
            ['name' => 'JBL', 'slug' => 'jbl'],
            ['name' => 'Kingston', 'slug' => 'kingston'],
            ['name' => 'Western Digital', 'slug' => 'western-digital'],
            ['name' => 'Logitech', 'slug' => 'logitech'],
            ['name' => 'Corsair', 'slug' => 'corsair'],
            ['name' => 'SteelSeries', 'slug' => 'steelseries'],
            ['name' => 'Baseus', 'slug' => 'baseus'],
            ['name' => 'Microsoft', 'slug' => 'microsoft'],
            ['name' => 'Huawei', 'slug' => 'huawei'],
            ['name' => 'Honor', 'slug' => 'honor'],
            ['name' => 'Dell', 'slug' => 'dell'],
            ['name' => 'HP', 'slug' => 'hp'],
            ['name' => 'SanDisk', 'slug' => 'sandisk'],
        ];

        $brandModels = [];
        foreach ($brandsData as $b) {
            $brandModels[$b['slug']] = Brand::firstOrCreate(
                ['slug' => $b['slug']],
                ['name' => $b['name'], 'is_active' => true, 'sort_order' => 0]
            );
        }

        $categoriesData = [
            ['name' => 'Smartphones', 'slug' => 'smartphones'],
            ['name' => 'Tablets', 'slug' => 'tablets'],
            ['name' => 'Laptops', 'slug' => 'laptops'],
            ['name' => 'Headphones & Headsets', 'slug' => 'headphones'],
            ['name' => 'Bluetooth Speakers', 'slug' => 'speakers'],
            ['name' => 'Power Banks', 'slug' => 'powerbanks'],
            ['name' => 'Smartwatches', 'slug' => 'smartwatches'],
            ['name' => 'Flash Drives', 'slug' => 'flash-memory'],
            ['name' => 'External Drives & SSDs', 'slug' => 'storage'],
            ['name' => 'Keyboards & Mice', 'slug' => 'keyboards-mice'],
            ['name' => 'Monitors & Displays', 'slug' => 'monitors'],
            ['name' => 'Gaming Consoles & Gear', 'slug' => 'gaming'],
            ['name' => 'Cables & Wall Chargers', 'slug' => 'cables-chargers'],
            ['name' => 'Cases & Screen Protectors', 'slug' => 'cases-covers'],
        ];

        $categoryModels = [];
        foreach ($categoriesData as $c) {
            $categoryModels[$c['slug']] = Category::firstOrCreate(
                ['slug' => $c['slug']],
                ['name' => $c['name'], 'is_active' => true, 'sort_order' => 0]
            );
        }

        // All prices in integer USD cents
        $templates = [
            ['cat' => 'smartphones', 'brand' => 'samsung', 'prefix' => 'Samsung Galaxy S24 Ultra 5G Unlocked', 'model' => 'Galaxy S24 Ultra', 'sku_pfx' => 'SAM-S24U', 'price' => 119900, 'count' => 6],
            ['cat' => 'smartphones', 'brand' => 'samsung', 'prefix' => 'Samsung Galaxy A55 5G Smartphone', 'model' => 'Galaxy A55', 'sku_pfx' => 'SAM-A55', 'price' => 44900, 'count' => 6],
            ['cat' => 'smartphones', 'brand' => 'apple', 'prefix' => 'Apple iPhone 13 128GB Unlocked', 'model' => 'iPhone 13', 'sku_pfx' => 'APL-IP13', 'price' => 59900, 'count' => 6],
            ['cat' => 'smartphones', 'brand' => 'apple', 'prefix' => 'Apple iPhone 15 128GB Smartphone', 'model' => 'iPhone 15', 'sku_pfx' => 'APL-IP15', 'price' => 79900, 'count' => 4],
            ['cat' => 'smartphones', 'brand' => 'xiaomi', 'prefix' => 'Xiaomi Redmi Note 13 Pro Plus 5G', 'model' => 'Redmi Note 13 Pro', 'sku_pfx' => 'XIA-RN13P', 'price' => 37900, 'count' => 4],
            ['cat' => 'smartphones', 'brand' => 'xiaomi', 'prefix' => 'Xiaomi Poco X6 Pro 5G Smartphone', 'model' => 'Poco X6 Pro', 'sku_pfx' => 'XIA-PX6P', 'price' => 34900, 'count' => 4],

            ['cat' => 'laptops', 'brand' => 'asus', 'prefix' => 'ASUS ROG Strix G16 16-Inch Gaming Laptop', 'model' => 'ROG Strix G16', 'sku_pfx' => 'ASUS-G16', 'price' => 149900, 'count' => 6],
            ['cat' => 'laptops', 'brand' => 'asus', 'prefix' => 'ASUS Vivobook 15 16GB RAM Laptop', 'model' => 'Vivobook 15', 'sku_pfx' => 'ASUS-VB15', 'price' => 64900, 'count' => 6],
            ['cat' => 'laptops', 'brand' => 'lenovo', 'prefix' => 'Lenovo Legion 5 Pro 165Hz Gaming Laptop', 'model' => 'Legion 5 Pro', 'sku_pfx' => 'LEN-LEG5', 'price' => 139900, 'count' => 6],
            ['cat' => 'laptops', 'brand' => 'lenovo', 'prefix' => 'Lenovo IdeaPad Slim 3 15.6-Inch Laptop', 'model' => 'IdeaPad Slim 3', 'sku_pfx' => 'LEN-IPS3', 'price' => 49900, 'count' => 4],
            ['cat' => 'laptops', 'brand' => 'apple', 'prefix' => 'Apple MacBook Air M2 13.6-Inch 16GB', 'model' => 'MacBook Air M2', 'sku_pfx' => 'APL-MBA-M2', 'price' => 109900, 'count' => 4],
            ['cat' => 'laptops', 'brand' => 'dell', 'prefix' => 'Dell Vostro 3520 15.6-Inch Business Laptop', 'model' => 'Vostro 3520', 'sku_pfx' => 'DEL-V3520', 'price' => 62900, 'count' => 4],

            ['cat' => 'headphones', 'brand' => 'sony', 'prefix' => 'Sony WH-1000XM5 Wireless Noise-Canceling Headphones', 'model' => 'WH-1000XM5', 'sku_pfx' => 'SONY-WH1000XM5', 'price' => 34900, 'count' => 6],
            ['cat' => 'headphones', 'brand' => 'apple', 'prefix' => 'Apple AirPods Pro 2 USB-C Earbuds', 'model' => 'AirPods Pro 2', 'sku_pfx' => 'APL-AIRPODS-P2', 'price' => 24900, 'count' => 6],
            ['cat' => 'headphones', 'brand' => 'anker', 'prefix' => 'Anker Soundcore Space One Wireless Headphones', 'model' => 'Space One', 'sku_pfx' => 'ANK-SP-ONE', 'price' => 9999, 'count' => 6],
            ['cat' => 'speakers', 'brand' => 'jbl', 'prefix' => 'JBL Charge 5 Waterproof Portable Bluetooth Speaker', 'model' => 'Charge 5', 'sku_pfx' => 'JBL-CHG5', 'price' => 17900, 'count' => 6],
            ['cat' => 'speakers', 'brand' => 'sony', 'prefix' => 'Sony SRS-XB100 Compact Bluetooth Speaker', 'model' => 'SRS-XB100', 'sku_pfx' => 'SNY-XB100', 'price' => 5999, 'count' => 6],

            ['cat' => 'powerbanks', 'brand' => 'anker', 'prefix' => 'Anker 737 PowerCore 24000 140W Power Bank', 'model' => 'PowerCore 24000', 'sku_pfx' => 'ANK-737-24K', 'price' => 12999, 'count' => 5],
            ['cat' => 'powerbanks', 'brand' => 'xiaomi', 'prefix' => 'Xiaomi 20000mAh Fast-Charge Power Bank', 'model' => 'Mi Power Bank 20000', 'sku_pfx' => 'XIA-PB20K', 'price' => 3499, 'count' => 5],
            ['cat' => 'cables-chargers', 'brand' => 'samsung', 'prefix' => 'Samsung 25W Super Fast USB-C Wall Charger', 'model' => '25W Adapter', 'sku_pfx' => 'SAM-25W-WLL', 'price' => 1999, 'count' => 5],
            ['cat' => 'cables-chargers', 'brand' => 'anker', 'prefix' => 'Anker PowerLine III USB-C to Lightning Cable', 'model' => 'PowerLine III', 'sku_pfx' => 'ANK-CBL-C2L', 'price' => 1799, 'count' => 5],
            ['cat' => 'cables-chargers', 'brand' => 'baseus', 'prefix' => 'Baseus GaN 5 Pro 65W 3-Port Fast Charger', 'model' => 'GaN 65W', 'sku_pfx' => 'BAS-GAN-65W', 'price' => 3999, 'count' => 5],

            ['cat' => 'keyboards-mice', 'brand' => 'logitech', 'prefix' => 'Logitech G502 HERO 25K Gaming Mouse', 'model' => 'G502 HERO', 'sku_pfx' => 'LOG-G502-HERO', 'price' => 4999, 'count' => 5],
            ['cat' => 'keyboards-mice', 'brand' => 'logitech', 'prefix' => 'Logitech G413 SE Mechanical Gaming Keyboard', 'model' => 'G413 SE', 'sku_pfx' => 'LOG-KB-G413', 'price' => 6999, 'count' => 5],
            ['cat' => 'keyboards-mice', 'brand' => 'corsair', 'prefix' => 'Corsair K55 Wireless Desktop Keyboard & Mouse Combo', 'model' => 'K55 Combo', 'sku_pfx' => 'COR-KM7020', 'price' => 5999, 'count' => 5],
            ['cat' => 'keyboards-mice', 'brand' => 'asus', 'prefix' => 'ASUS ROG Gladius III Wireless Gaming Mouse', 'model' => 'Gladius III', 'sku_pfx' => 'ASUS-MS-GLAD', 'price' => 8999, 'count' => 5],
            ['cat' => 'keyboards-mice', 'brand' => 'steelseries', 'prefix' => 'SteelSeries Apex 3 Whisper-Quiet Gaming Keyboard', 'model' => 'Apex 3', 'sku_pfx' => 'SS-KB-601', 'price' => 4999, 'count' => 5],

            ['cat' => 'storage', 'brand' => 'kingston', 'prefix' => 'Kingston KC3000 1TB PCIe 4.0 NVMe SSD', 'model' => 'KC3000 SSD', 'sku_pfx' => 'KNG-SSD-1TB-NVME', 'price' => 8999, 'count' => 5],
            ['cat' => 'storage', 'brand' => 'western-digital', 'prefix' => 'Western Digital My Passport 2TB External Drive', 'model' => 'My Passport 2TB', 'sku_pfx' => 'WD-PASSPORT-2TB', 'price' => 7499, 'count' => 5],
            ['cat' => 'storage', 'brand' => 'sandisk', 'prefix' => 'SanDisk Extreme 2TB Rugged External Drive', 'model' => 'Extreme 2TB', 'sku_pfx' => 'SD-EXT-2TB', 'price' => 11999, 'count' => 5],
            ['cat' => 'flash-memory', 'brand' => 'kingston', 'prefix' => 'Kingston DataTraveler Exodia 64GB USB Flash Drive', 'model' => 'DT Exodia 64G', 'sku_pfx' => 'KNG-FL-64G', 'price' => 999, 'count' => 5],
            ['cat' => 'flash-memory', 'brand' => 'sandisk', 'prefix' => 'SanDisk Ultra 128GB USB 3.2 Flash Drive', 'model' => 'Ultra 128G', 'sku_pfx' => 'SD-UV128-128', 'price' => 1599, 'count' => 5],

            ['cat' => 'gaming', 'brand' => 'sony', 'prefix' => 'Sony PlayStation 5 Slim 1TB Console', 'model' => 'PlayStation 5 Slim', 'sku_pfx' => 'SNY-PS5-SLIM-1TB', 'price' => 49900, 'count' => 5],
            ['cat' => 'gaming', 'brand' => 'microsoft', 'prefix' => 'Microsoft Xbox Series X 1TB Console', 'model' => 'Xbox Series X', 'sku_pfx' => 'MS-XBOX-SX-1T', 'price' => 49900, 'count' => 5],
            ['cat' => 'gaming', 'brand' => 'sony', 'prefix' => 'Sony DualSense Wireless Controller for PS5', 'model' => 'DualSense Controller', 'sku_pfx' => 'SNY-DUALSENSE-WHT', 'price' => 6999, 'count' => 5],
            ['cat' => 'monitors', 'brand' => 'asus', 'prefix' => 'ASUS TUF Gaming VG279Q3A 180Hz Monitor', 'model' => 'TUF VG279Q3A', 'sku_pfx' => 'ASUS-MON-VG27', 'price' => 24900, 'count' => 5],
            ['cat' => 'monitors', 'brand' => 'samsung', 'prefix' => 'Samsung Odyssey G3 24-Inch 144Hz Gaming Monitor', 'model' => 'Odyssey G3', 'sku_pfx' => 'SAM-MON-G3-24', 'price' => 17900, 'count' => 5],

            ['cat' => 'smartwatches', 'brand' => 'samsung', 'prefix' => 'Samsung Galaxy Watch 6 44mm Smartwatch', 'model' => 'Galaxy Watch 6', 'sku_pfx' => 'SAM-GW6-44', 'price' => 27900, 'count' => 5],
            ['cat' => 'smartwatches', 'brand' => 'apple', 'prefix' => 'Apple Watch Series 9 Aluminum 45mm Smartwatch', 'model' => 'Apple Watch Series 9', 'sku_pfx' => 'APL-AW9-45', 'price' => 39900, 'count' => 5],
            ['cat' => 'tablets', 'brand' => 'apple', 'prefix' => 'Apple iPad Pro M4 11-Inch 256GB Wi-Fi Tablet', 'model' => 'iPad Pro M4', 'sku_pfx' => 'APL-IPAD-M4-256', 'price' => 99900, 'count' => 5],
        ];

        $productCount = 0;
        $now = now();

        foreach ($templates as $tmpl) {
            $cat = $categoryModels[$tmpl['cat']];
            $brand = $brandModels[$tmpl['brand']];

            for ($i = 1; $i <= $tmpl['count']; $i++) {
                $suffix = $i > 1 ? " Edition {$i}" : '';
                $name = $tmpl['prefix'] . $suffix;
                $slug = Str::slug($tmpl['model'] . "-{$productCount}-" . Str::random(4));

                $product = Product::create([
                    'brand_id' => $brand->id,
                    'name' => $name,
                    'slug' => $slug,
                    'short_description' => "Explore specs and key features for {$name} with manufacturer warranty and fast shipping.",
                    'description' => "Full Product Overview: The {$tmpl['model']} by {$brand->name} delivers dependable daily performance, precision build quality, and verified compatibility.",
                    'status' => ProductStatus::Active,
                    'is_returnable' => true,
                    'return_window_days' => 7,
                    'is_featured' => ($productCount % 10 === 0),
                    'min_price_cents' => $tmpl['price'],
                    'max_price_cents' => $tmpl['price'] + 2000,
                    'is_in_stock' => true,
                    'published_at' => $now,
                ]);

                $product->categories()->sync([$cat->id]);

                $sku = $tmpl['sku_pfx'] . ($i > 1 ? "-V{$i}" : '');
                ProductVariant::create([
                    'product_id' => $product->id,
                    'sku' => $sku,
                    'price_cents' => $tmpl['price'],
                    'stock' => 50,
                    'is_active' => true,
                    'is_default' => true,
                ]);

                SearchOutboxService::enqueueProduct($product->id, 'upsert');
                $productCount++;
            }
        }

        $this->command?->info("✓ Successfully seeded {$productCount} English search fixture products.");
    }
}
