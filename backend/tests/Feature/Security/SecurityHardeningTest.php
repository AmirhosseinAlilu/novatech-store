<?php

use App\Actions\Catalog\UploadProductImage;
use App\Enums\ReturnCondition;
use App\Enums\ReturnReason;
use App\Enums\ReturnStatus;
use App\Models\BlogCategory;
use App\Models\Integrations\AgentDraft;
use App\Models\Orders\Order;
use App\Models\Product;
use App\Models\Question;
use App\Models\Returns\ReturnImage;
use App\Models\Returns\ReturnItem;
use App\Models\Returns\ReturnRequest;
use App\Models\User;
use App\Services\Integrations\ApiClientService;
use Database\Seeders\AdminPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function makeJpegBytesWithTrailingPhpPayload(string $payload = '<?php echo "evil"; ?>'): string
{
    $canvas = imagecreatetruecolor(24, 24);
    ob_start();
    imagejpeg($canvas, null, 90);
    $rawJpeg = (string) ob_get_clean();
    imagedestroy($canvas);

    return $rawJpeg . $payload;
}

describe('Return Image Upload Hardening & IDOR', function () {
    beforeEach(function () {
        Storage::fake('public');
    });

    it('re-encodes return images through GD, strips embedded php payloads, and sanitizes file_name', function () {
        $customer = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $customer->id]);
        $returnRequest = ReturnRequest::create([
            'order_id' => $order->id,
            'user_id' => $customer->id,
            'status' => ReturnStatus::Draft,
        ]);

        $maliciousJpeg = makeJpegBytesWithTrailingPhpPayload('<?php phpinfo(); ?>');
        $file = UploadedFile::fake()->createWithContent('../../evil<script>.php.jpg', $maliciousJpeg);

        $response = $this->actingAs($customer)
            ->postJson("/api/v1/returns/{$returnRequest->number}/images", [
                'image' => $file,
            ]);

        $response->assertCreated();

        $image = ReturnImage::findOrFail($response->json('data.id'));

        expect($image->path)->toMatch("#^returns/{$returnRequest->id}/[a-zA-Z0-9]{40}\.jpg$#")
            ->and($image->thumb_path)->toMatch("#^returns/{$returnRequest->id}/[a-zA-Z0-9]{40}_thumb\.jpg$#")
            ->and($image->mime_type)->toBe('image/jpeg')
            ->and($image->file_name)->not->toContain('..')
            ->and($image->file_name)->not->toContain('/')
            ->and($image->file_name)->not->toContain('<');

        Storage::disk('public')->assertExists($image->path);
        Storage::disk('public')->assertExists($image->thumb_path);

        $storedBytes = Storage::disk('public')->get($image->path);
        expect($storedBytes)->not->toContain('<?php')
            ->and($storedBytes)->not->toContain('phpinfo');
    });

    it('rejects polyglot php payload disguised as return jpg image', function () {
        $customer = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $customer->id]);
        $returnRequest = ReturnRequest::create([
            'order_id' => $order->id,
            'user_id' => $customer->id,
            'status' => ReturnStatus::Draft,
        ]);

        $polyglot = "GIF89a\x01\x00\x01\x00\x80\x00\x00\xff\xff\xff\x00\x00\x00!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;<?php phpinfo(); ?>";
        $file = UploadedFile::fake()->createWithContent('exploit.jpg', $polyglot);

        $this->actingAs($customer)
            ->postJson("/api/v1/returns/{$returnRequest->number}/images", [
                'image' => $file,
            ])
            ->assertStatus(422);
    });

    it('blocks cross-return IDOR when return_item_id belongs to another customer return request', function () {
        $victim = User::factory()->create();
        $victimOrder = Order::factory()->create(['user_id' => $victim->id]);
        $victimReturn = ReturnRequest::create([
            'order_id' => $victimOrder->id,
            'user_id' => $victim->id,
            'status' => ReturnStatus::Draft,
        ]);
        $victimItem = ReturnItem::create([
            'return_request_id' => $victimReturn->id,
            'order_item_id' => null,
            'quantity' => 1,
            'reason_code' => ReturnReason::Defective->value,
            'condition' => ReturnCondition::Damaged->value,
        ]);

        $attacker = User::factory()->create();
        $attackerOrder = Order::factory()->create(['user_id' => $attacker->id]);
        $attackerReturn = ReturnRequest::create([
            'order_id' => $attackerOrder->id,
            'user_id' => $attacker->id,
            'status' => ReturnStatus::Draft,
        ]);

        $validImage = UploadedFile::fake()->image('evidence.jpg', 300, 300);

        $this->actingAs($attacker)
            ->postJson("/api/v1/returns/{$attackerReturn->number}/images", [
                'image' => $validImage,
                'return_item_id' => $victimItem->id,
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'return_item_id');
    });
});

describe('Product Image Upload Hardening', function () {
    beforeEach(function () {
        Storage::fake('public');
        config()->set('catalog.images.disk', 'public');
    });

    it('strips embedded php trailing bytes from uploaded product images while preserving ULID path', function () {
        $product = Product::factory()->active()->create();
        $file = UploadedFile::fake()->createWithContent('product.jpg', makeJpegBytesWithTrailingPhpPayload('<?php echo "owned"; ?>'));

        $productImage = app(UploadProductImage::class)->execute($product, $file);

        expect(basename($productImage->path))->toMatch('/^[0-9a-z]{26}\.jpg$/')
            ->and(Storage::disk('public')->get($productImage->path))->not->toContain('<?php')
            ->and(Storage::disk('public')->get($productImage->path))->not->toContain('owned');
    });

    it('rejects product decompression bombs above pixel limit', function () {
        $product = Product::factory()->active()->create();
        $bomb = UploadedFile::fake()->image('bomb.png', 6000, 6000);

        expect(fn () => app(UploadProductImage::class)->execute($product, $bomb))
            ->toThrow(ValidationException::class);
    });
});

describe('Secrets, Redirects, Auth Reset & Search Escape', function () {
    it('rejects old hardcoded sms webhook secret when MESSAGING_WEBHOOK_SECRET is unset', function () {
        config()->set('messaging.webhook_secret', '');

        $this->postJson('/api/v1/webhooks/sms/inbound/kavenegar/test-webhook-secret-phase-18', [
            'from' => '+15551234567',
            'message' => 'STOP',
        ])->assertStatus(401);
    });

    it('redirects /login using configured shop.frontend_url instead of hardcoded localhost', function () {
        config()->set('shop.frontend_url', 'https://shop.example.com');

        $this->get('/login')
            ->assertRedirect('https://shop.example.com/login');
    });

    it('rotates remember_token and revokes tokens on password reset', function () {
        $user = User::factory()->create([
            'remember_token' => 'old-remember-token-1234567890',
        ]);
        $user->createToken('test-device');
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewStrongPass!987',
            'password_confirmation' => 'NewStrongPass!987',
        ])->assertOk();

        $fresh = $user->fresh();
        expect($fresh->remember_token)->not->toBe('old-remember-token-1234567890')
            ->and(strlen((string) $fresh->remember_token))->toBe(60)
            ->and($fresh->tokens()->count())->toBe(0);
    });

    it('escapes SQL LIKE wildcards in admin user search', function () {
        $this->seed(AdminPermissionsSeeder::class);
        $admin = User::factory()->admin()->create(['email' => 'admin-search@example.com']);
        User::factory()->create(['name' => 'Regular Customer', 'email' => 'regular@example.com']);
        $literalPercent = User::factory()->create(['name' => '100% Real', 'email' => 'percent@example.com']);

        $res = $this->actingAs($admin)
            ->getJson('/api/v1/admin/users?search=%25')
            ->assertOk();

        $ids = collect($res->json('data'))->pluck('id')->all();
        expect($ids)->toContain($literalPercent->id)
            ->and($ids)->not->toContain($admin->id);
    });
});

describe('Blog XSS Block URL Guard, Agent Draft Limits & Throttling', function () {
    it('rejects javascript, data, protocol-relative, and external http image block URLs', function (string $badUrl) {
        $this->seed(AdminPermissionsSeeder::class);
        $admin = User::factory()->admin()->create();
        $category = BlogCategory::factory()->create();

        $this->actingAs($admin)
            ->postJson(route('api.v1.admin.blog.posts.store'), [
                'category_id' => $category->id,
                'title' => 'Image URL Security Test',
                'blocks' => [
                    [
                        'type' => 'image',
                        'data' => [
                            'url' => $badUrl,
                            'alt' => 'test',
                        ],
                    ],
                ],
                'status' => 'draft',
            ])
            ->assertStatus(422);
    })->with([
        'javascript scheme' => ['javascript:alert(1)'],
        'data svg script' => ['data:image/svg+xml,<svg onload=alert(1)>'],
        'protocol relative' => ['//evil.example/img.png'],
        'insecure external http' => ['http://evil.example/img.png'],
    ]);

    it('allows relative and https image block URLs', function (string $goodUrl) {
        $this->seed(AdminPermissionsSeeder::class);
        $admin = User::factory()->admin()->create();
        $category = BlogCategory::factory()->create();

        $this->actingAs($admin)
            ->postJson(route('api.v1.admin.blog.posts.store'), [
                'category_id' => $category->id,
                'title' => 'Valid Image URL Test ' . Str::random(6),
                'blocks' => [
                    [
                        'type' => 'image',
                        'data' => [
                            'url' => $goodUrl,
                            'alt' => 'valid',
                        ],
                    ],
                ],
                'status' => 'draft',
            ])
            ->assertCreated();
    })->with([
        'relative storage path' => ['/storage/blog/example.webp'],
        'https url' => ['https://cdn.example.com/blog/example.webp'],
    ]);

    it('rejects oversized agent draft payloads and caps pending drafts per client', function () {
        config()->set('integrations.enabled', true);
        $issued = ApiClientService::createClient([
            'name' => 'Security Test Agent',
            'scopes' => ['drafts:write'],
        ]);
        $client = $issued['client'];
        $apiKey = $issued['key'];
        $question = Question::factory()->create();

        // 1. Oversized content > 16KB
        $this->withHeaders([
            'Authorization' => "Bearer {$apiKey}",
        ])->postJson('/api/v1/agent/drafts', [
            'type' => 'answer',
            'target_type' => 'question',
            'target_id' => $question->id,
            'content' => ['text' => str_repeat('a', 17000)],
        ])->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'content');

        // 2. Cap at 200 pending drafts per client
        AgentDraft::factory()->count(200)->create([
            'client_id' => $client->id,
            'target_type' => 'question',
            'target_id' => $question->id,
            'status' => 'pending',
        ]);

        $this->withHeaders([
            'Authorization' => "Bearer {$apiKey}",
        ])->postJson('/api/v1/agent/drafts', [
            'type' => 'answer',
            'target_type' => 'question',
            'target_id' => $question->id,
            'content' => ['text' => 'valid short draft'],
        ])->assertStatus(429)
            ->assertJsonPath('errors.0.code', 'draft_queue_full');
    });

    it('rate limits otp/verify endpoint after excessive failed attempts', function () {
        $multiplier = max(1, (int) config('shop.rate_limit_multiplier', 1));
        $limit = 10 * $multiplier;

        for ($i = 0; $i < $limit; $i++) {
            $res = $this->spa()->postJson('/api/v1/auth/otp/verify', [
                'challenge_id' => (string) Str::uuid(),
                'code' => '000000',
            ]);
            expect($res->status())->not->toBe(429);
        }

        $this->spa()->postJson('/api/v1/auth/otp/verify', [
            'challenge_id' => (string) Str::uuid(),
            'code' => '000000',
        ])->assertStatus(429);
    });
});
