<?php

namespace Tests\Feature\Contracts;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Province;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * M2: API Contract Tests
 *
 * Verifies that real HTTP responses adhere strictly to the published
 * contract fixtures in docs/api/fixtures/*.json and match the unified API envelope.
 */
describe('API Contract Verification', function () {
    it('verifies all contract fixtures have valid envelope keys and structure', function () {
        $fixturesDir = base_path('../docs/api/fixtures');
        expect(is_dir($fixturesDir))->toBeTrue();

        $fixtureFiles = glob($fixturesDir . '/*.json');
        expect($fixtureFiles)->not->toBeEmpty();

        foreach ($fixtureFiles as $file) {
            $content = file_get_contents($file);
            $json = json_decode($content, true);
            $filename = basename($file);

            expect($json)->toBeArray("Fixture {$filename} is not valid JSON");
            expect(array_key_exists('success', $json))->toBeTrue("Fixture {$filename} missing 'success'");
            expect(array_key_exists('data', $json))->toBeTrue("Fixture {$filename} missing 'data'");
            expect(array_key_exists('meta', $json))->toBeTrue("Fixture {$filename} missing 'meta'");
            expect(array_key_exists('errors', $json))->toBeTrue("Fixture {$filename} missing 'errors'");

            if (! $json['success']) {
                expect($json['errors'])->toBeArray("Fixture {$filename} errors must be array");
                foreach ($json['errors'] as $error) {
                    expect($error)->toHaveKey('code')
                        ->and($error)->toHaveKey('message')
                        ->and(array_key_exists('field', $error))->toBeTrue();
                }
            }
        }
    });

    it('matches GET /api/v1/health against health contract fixture', function () {
        $fixture = json_decode(file_get_contents(base_path('../docs/api/fixtures/health.json')), true);

        $response = $this->getJson('/api/v1/health');
        $response->assertOk();

        $json = $response->json();
        expect($json['success'])->toBe($fixture['success'])
            ->and($json['data'])->toBe($fixture['data'])
            ->and($json['errors'])->toBe($fixture['errors']);
    });

    it('matches GET /api/v1/auth/me against auth-user contract fixture structure', function () {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');

        $response = $this->spa()->getJson('/api/v1/auth/me');
        $response->assertOk();

        $json = $response->json();
        expect($json['success'])->toBeTrue()
            ->and($json['data'])->toHaveKeys(['id', 'name', 'email', 'role', 'created_at', 'updated_at'])
            ->and($json['data']['email'])->toBe($user->email)
            ->and($json['errors'])->toBeEmpty();
    });

    it('matches 401 unauthenticated response structure against error-401 contract', function () {
        $response = $this->getJson('/api/v1/auth/me');
        $response->assertStatus(401);

        $json = $response->json();
        expect($json['success'])->toBeFalse()
            ->and($json['data'])->toBeNull()
            ->and($json['errors'])->not->toBeEmpty()
            ->and($json['errors'][0])->toHaveKeys(['code', 'message', 'field']);
    });

    it('matches 404 not found response structure against error-404 contract', function () {
        $response = $this->getJson('/api/v1/products/does-not-exist-at-all');
        $response->assertNotFound();

        $json = $response->json();
        expect($json['success'])->toBeFalse()
            ->and($json['data'])->toBeNull()
            ->and($json['errors'])->not->toBeEmpty()
            ->and($json['errors'][0])->toHaveKeys(['code', 'message', 'field']);
    });

    it('matches 422 validation response structure against error-422 contract', function () {
        $response = $this->spa()->postJson('/api/v1/auth/register', []);
        $response->assertStatus(422);

        $json = $response->json();
        expect($json['success'])->toBeFalse()
            ->and($json['data'])->toBeNull()
            ->and($json['errors'])->not->toBeEmpty();

        foreach ($json['errors'] as $err) {
            expect($err)->toHaveKeys(['code', 'message', 'field'])
                ->and($err['code'])->toBe('VALIDATION_ERROR');
        }
    });

    it('matches GET /api/v1/categories against catalog-categories contract structure', function () {
        Category::factory()->create(['name' => 'Electronics', 'slug' => 'digital']);

        $response = $this->getJson('/api/v1/categories');
        $response->assertOk();

        $json = $response->json();
        expect($json['success'])->toBeTrue()
            ->and($json['data'])->toBeArray()
            ->and($json['data'][0])->toHaveKeys(['id', 'name', 'slug']);
    });

    it('matches GET /api/v1/products against catalog-products contract structure', function () {
        $cat = Category::factory()->create();
        $brand = Brand::factory()->create();
        $product = Product::factory()->active()->create([
            'brand_id' => $brand->id,
        ]);
        $product->categories()->attach($cat->id);
        ProductVariant::factory()->forProduct($product)->create([
            'price_cents' => 49_900,
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/v1/products');
        $response->assertOk();

        $json = $response->json();
        expect($json['success'])->toBeTrue()
            ->and($json['data'])->toBeArray()
            ->and($json['data'][0])->toHaveKeys(['id', 'name', 'slug', 'price', 'category'])
            ->and($json['meta'])->toHaveKeys(['current_page', 'per_page', 'total']);
    });
});
