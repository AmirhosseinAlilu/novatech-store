<?php

namespace Tests\Feature\E2E;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Orders\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\E2ESeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

final class E2EInfraTest extends TestCase
{
    use RefreshDatabase;

    public function test_e2e_reset_refuses_when_app_env_is_not_e2e(): void
    {
        config(['app.env' => 'testing']);
        config(['database.connections.mysql.database' => 'shop_e2e']);

        $exitCode = Artisan::call('e2e:reset');
        $output = Artisan::output();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('Refusing: e2e:reset is only permitted when APP_ENV=e2e', $output);
    }

    public function test_e2e_reset_refuses_when_database_does_not_match_e2e_suffix(): void
    {
        config(['app.env' => 'e2e']);
        config(['database.connections.mysql.database' => 'shop_production']);

        $exitCode = Artisan::call('e2e:reset');
        $output = Artisan::output();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('does not match /_e2e$/', $output);
    }

    public function test_e2e_seeder_is_deterministic_and_matches_seed_data_fixture(): void
    {
        // First run
        $this->seed(E2ESeeder::class);

        $admin = User::where('email', 'admin@shop.test')->first();
        $buyer1 = User::where('email', 'buyer1@shop.test')->first();
        $this->assertNotNull($admin);
        $this->assertNotNull($buyer1);
        $this->assertTrue($admin->hasRole(\App\Enums\UserRole::Admin));
        $this->assertTrue($buyer1->hasRole(\App\Enums\UserRole::Customer));

        $product = Product::where('slug', 'samsung-galaxy-s24-ultra')->first();
        $this->assertNotNull($product);
        $this->assertCount(2, $product->variants);

        $variant = ProductVariant::where('sku', 'S24-BLK-256')->first();
        $this->assertNotNull($variant);
        $this->assertSame(99_900, $variant->price_cents);

        $raceProduct = Product::where('slug', 'race-product-single-stock')->first();
        $this->assertNotNull($raceProduct);
        $raceVariant = $raceProduct->variants->first();
        $this->assertSame(1, $raceVariant->stock);

        $coupon = Coupon::where('code', 'E2E10')->first();
        $this->assertNotNull($coupon);
        $this->assertTrue($coupon->is_active);

        $order = Order::where('number', 'ORD-E2E-DELIV01')->first();
        $this->assertNotNull($order);
        $this->assertSame('delivered', $order->status->value);

        // Second run to verify idempotency / determinism
        $this->seed(E2ESeeder::class);

        $this->assertSame(1, User::where('email', 'admin@shop.test')->count());
        $this->assertSame(1, Product::where('slug', 'samsung-galaxy-s24-ultra')->count());
        $this->assertSame(1, ProductVariant::where('sku', 'S24-BLK-256')->count());
        $this->assertSame(1, Order::where('number', 'ORD-E2E-DELIV01')->count());
    }

    public function test_env_e2e_example_contains_no_real_secrets(): void
    {
        $path = base_path('.env.e2e.example');
        $this->assertFileExists($path);

        $content = (string) file_get_contents($path);

        $this->assertStringContainsString('APP_ENV=e2e', $content);
        $this->assertStringContainsString('DB_DATABASE=shop_e2e', $content);
        $this->assertStringContainsString('DB_PASSWORD=', $content);
        // Ensure no AWS or live payment tokens
        $this->assertStringNotContainsString('AKIA', $content);
        $this->assertStringNotContainsString('zarinpal_merchant', $content);
    }
}
