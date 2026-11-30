<?php

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Admin product images
|--------------------------------------------------------------------------
|
| Phase 4 §4 (images: path, alt text, ordering, primary designation), §11
| (upload security: validate MIME and size, generate safe filenames, never
| trust a client-supplied path, prevent executable uploads, never expose server
| filesystem paths, do not delete a file that is still referenced) and §13.
|
| The disk is faked throughout, so nothing is written to storage/app/public and
| the assertions are about what the API did, not what this machine happens to
| have on disk.
*/

beforeEach(function () {
    $this->signInAsAdmin();
    Storage::fake('public', ['url' => 'http://cdn.test/storage']);
});

it('stores an uploaded image and reads its metadata off the bytes', function () {
    $product = Product::factory()->create();

    $response = $this->spa()->post("/api/v1/admin/products/{$product->id}/images", [
        'image' => UploadedFile::fake()->image('holiday-photo.jpg', 800, 600),
        'alt_text' => 'Front view',
    ])->assertStatus(201);

    $response->assertJsonPath('success', true)
        ->assertJsonPath('data.product_id', $product->id)
        ->assertJsonPath('data.variant_id', null)
        ->assertJsonPath('data.alt_text', 'Front view')
        ->assertJsonPath('data.mime', 'image/jpeg')
        ->assertJsonPath('data.width', 800)
        ->assertJsonPath('data.height', 600)
        ->assertJsonPath('data.is_primary', false)
        ->assertJsonPath('errors', []);

    $image = ProductImage::query()->sole();

    expect($image->size_bytes)->toBeGreaterThan(0)
        ->and($image->width)->toBe(800);

    Storage::disk('public')->assertExists($image->path);
});

it('never uses the client\'s filename or path', function () {
    // §11: "generate safe filenames/storage keys"; "Never trust client-supplied
    // file paths". The upload's own name is discarded, and the key is built
    // from the product id plus a ULID — nothing the client controls.
    $product = Product::factory()->create();

    $this->spa()->post("/api/v1/admin/products/{$product->id}/images", [
        'image' => UploadedFile::fake()->image('../../evil.php.jpg', 10, 10),
    ])->assertStatus(201);

    $image = ProductImage::query()->sole();

    expect($image->path)->toStartWith("catalog/products/{$product->id}/")
        ->and($image->path)->not->toContain('evil')
        ->and($image->path)->not->toContain('..')
        // The extension is the one derived from the detected type, not the one
        // the client typed — and for a JPEG that is "jpg", which is why the
        // allow-list has to carry both spellings.
        ->and(basename($image->path))->toMatch('/^[0-9a-z]{26}\.jpg$/');
});

it('never exposes the storage key, the disk or a filesystem path', function () {
    $product = Product::factory()->create();

    $response = $this->spa()->post("/api/v1/admin/products/{$product->id}/images", [
        'image' => UploadedFile::fake()->image('shot.png'),
    ])->assertStatus(201);

    $image = $response->json('data');

    expect($image)->not->toHaveKey('path')
        ->and($image)->not->toHaveKey('disk')
        // Nothing in the payload is a server location. A backslash would mean a
        // Windows filesystem path leaked, and "laragon" is this project's own
        // root directory — either would name where the bytes live.
        ->and(json_encode($image, JSON_UNESCAPED_SLASHES))->not->toContain('\\')
        ->and(json_encode($image))->not->toContain('laragon')
        // The private root of the public disk, never the URL that fronts it.
        ->and(json_encode($image))->not->toContain('storage/app');
});

it('reports the url the configured disk actually serves', function () {
    $product = Product::factory()->create();

    $response = $this->spa()->post("/api/v1/admin/products/{$product->id}/images", [
        'image' => UploadedFile::fake()->image('shot.png'),
    ])->assertStatus(201);

    $image = ProductImage::query()->sole();

    // Asked of the disk, not assembled from the key (§11).
    expect($response->json('data.url'))->toBe('http://cdn.test/storage/'.$image->path);
});

it('reports no url at all when the disk has no public url', function () {
    // A private disk must yield null rather than a plausible link that 404s.
    config(['filesystems.disks.public.url' => null]);

    $product = Product::factory()->create();

    $this->spa()->post("/api/v1/admin/products/{$product->id}/images", [
        'image' => UploadedFile::fake()->image('shot.png'),
    ])->assertStatus(201)
        ->assertJsonPath('data.url', null);
});

it('appends each upload to the end of its gallery', function () {
    $product = Product::factory()->create();

    $first = $this->spa()->post("/api/v1/admin/products/{$product->id}/images", [
        'image' => UploadedFile::fake()->image('first.png'),
    ])->assertStatus(201);

    $second = $this->spa()->post("/api/v1/admin/products/{$product->id}/images", [
        'image' => UploadedFile::fake()->image('second.png'),
    ])->assertStatus(201);

    // An append-only counter rather than a 0-based index: the second upload
    // never collides with whatever position the first one took.
    expect($second->json('data.position'))->toBeGreaterThan($first->json('data.position'));
});

it('accepts an explicit gallery position', function () {
    $product = Product::factory()->create();

    $this->spa()->post("/api/v1/admin/products/{$product->id}/images", [
        'image' => UploadedFile::fake()->image('shot.png'),
        'position' => 7,
    ])->assertStatus(201)
        ->assertJsonPath('data.position', 7);
});

it('refuses a request with no file', function () {
    $product = Product::factory()->create();

    $this->spa()->postJson("/api/v1/admin/products/{$product->id}/images", ['alt_text' => 'Nothing'])
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'image');
});

it('refuses a file that is not an image', function () {
    $product = Product::factory()->create();

    $this->spa()->post("/api/v1/admin/products/{$product->id}/images", [
        'image' => UploadedFile::fake()->createWithContent('notes.txt', 'just some text'),
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'image');
});

it('refuses a script wearing an image extension', function () {
    // §11: "prevent executable uploads". The name says .jpg; the bytes are PHP.
    $product = Product::factory()->create();

    $this->spa()->post("/api/v1/admin/products/{$product->id}/images", [
        'image' => UploadedFile::fake()->createWithContent('shell.jpg', '<?php system($_GET["c"]); ?>'),
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'image');

    expect(ProductImage::query()->count())->toBe(0);
});

it('refuses an svg even though it is an image', function () {
    // An SVG is a script container in an <img> tag's clothing: it can carry
    // inline <script> and event handlers. It passes Laravel's `image` rule, so
    // the allow-list is what has to keep it out.
    $product = Product::factory()->create();

    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10">'
        .'<script>alert(1)</script></svg>';

    $this->spa()->post("/api/v1/admin/products/{$product->id}/images", [
        'image' => UploadedFile::fake()->createWithContent('logo.svg', $svg),
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'image');

    expect(ProductImage::query()->count())->toBe(0);
});

it('refuses a file above the size limit', function () {
    $product = Product::factory()->create();
    $limitKb = (int) config('catalog.images.max_kilobytes');

    $this->spa()->post("/api/v1/admin/products/{$product->id}/images", [
        'image' => UploadedFile::fake()->image('huge.jpg')->size($limitKb + 1),
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'image');

    expect(ProductImage::query()->count())->toBe(0);
});

it('files an image under a variant of the same product', function () {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->forProduct($product)->create();

    $this->spa()->post("/api/v1/admin/products/{$product->id}/images", [
        'image' => UploadedFile::fake()->image('red-shirt.png'),
        'variant_id' => $variant->id,
    ])->assertStatus(201)
        ->assertJsonPath('data.variant_id', $variant->id)
        ->assertJsonPath('data.product_id', $product->id);

    expect(ProductImage::query()->sole()->variant_id)->toBe($variant->id);
});

it('refuses a variant that belongs to another product', function () {
    // Without this check an admin could attach media to another product's
    // variant through this product's URL.
    $mine = Product::factory()->create();
    $theirs = Product::factory()->create();
    $theirVariant = ProductVariant::factory()->forProduct($theirs)->create();

    $this->spa()->post("/api/v1/admin/products/{$mine->id}/images", [
        'image' => UploadedFile::fake()->image('shot.png'),
        'variant_id' => $theirVariant->id,
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'variant_id');

    // Rejected at validation, so neither a row nor an orphaned file exists.
    expect(ProductImage::query()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

it('keeps one primary per gallery', function () {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->forProduct($product)->create();

    $variantShot = ProductImage::factory()->forVariant($variant)->primary()->create();

    $first = $this->spa()->post("/api/v1/admin/products/{$product->id}/images", [
        'image' => UploadedFile::fake()->image('main.png'),
        'is_primary' => true,
    ])->assertStatus(201)->json('data.id');

    $second = $this->spa()->post("/api/v1/admin/products/{$product->id}/images", [
        'image' => UploadedFile::fake()->image('other.png'),
        'is_primary' => true,
    ])->assertStatus(201)->json('data.id');

    expect(ProductImage::query()->find($first)->is_primary)->toBeFalse()
        ->and(ProductImage::query()->find($second)->is_primary)->toBeTrue()
        // A variant's gallery is a separate set: promoting a product image must
        // not demote the variant's own shot.
        ->and($variantShot->fresh()->is_primary)->toBeTrue();
});

it('honours a string "false" for is_primary', function () {
    $product = Product::factory()->create();

    $this->spa()->post("/api/v1/admin/products/{$product->id}/images", [
        'image' => UploadedFile::fake()->image('shot.png'),
        'is_primary' => 'false',
    ])->assertStatus(201)
        ->assertJsonPath('data.is_primary', false);

    // ...and the existing main image it would otherwise have demoted is intact.
    expect(ProductImage::query()->sole()->is_primary)->toBeFalse();
});

it('edits an image\'s alt text and position', function () {
    $product = Product::factory()->create();
    $image = ProductImage::factory()->create(['product_id' => $product->id]);

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}/images/{$image->id}", [
        'alt_text' => 'Camera close-up',
        'position' => 3,
    ])->assertOk()
        ->assertJsonPath('data.alt_text', 'Camera close-up')
        ->assertJsonPath('data.position', 3)
        // An omitted flag is left alone, not defaulted.
        ->assertJsonPath('data.is_primary', false);
});

it('promotes an image and demotes its gallery siblings', function () {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->forProduct($product)->create();

    $current = ProductImage::factory()->create([
        'product_id' => $product->id,
        'is_primary' => true,
    ]);
    $other = ProductImage::factory()->create(['product_id' => $product->id]);
    $variantShot = ProductImage::factory()->forVariant($variant)->primary()->create();

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}/images/{$other->id}", [
        'is_primary' => true,
    ])->assertOk()
        ->assertJsonPath('data.is_primary', true);

    expect($current->fresh()->is_primary)->toBeFalse()
        ->and($other->fresh()->is_primary)->toBeTrue()
        // Only one image is primary within the product gallery...
        ->and(ProductImage::query()->whereNull('variant_id')->where('is_primary', true)->count())->toBe(1)
        // ...and the variant's gallery was never in scope.
        ->and($variantShot->fresh()->is_primary)->toBeTrue();
});

it('never moves an image between galleries', function () {
    // The route resolved this image under the product's gallery; a variant_id in
    // the body must not silently change what a variant's picker shows.
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->forProduct($product)->create();
    $image = ProductImage::factory()->create(['product_id' => $product->id]);

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}/images/{$image->id}", [
        'variant_id' => $variant->id,
        'alt_text' => 'Still the product gallery',
    ])->assertOk();

    expect($image->fresh()->variant_id)->toBeNull();
});

it('refuses a path or disk sent by the client', function () {
    // §11: an image's location is not a client's to state. These fields are not
    // in the rules, so they are dropped rather than validated.
    $product = Product::factory()->create();
    $image = ProductImage::factory()->create([
        'product_id' => $product->id,
        'path' => 'catalog/products/1/real.png',
        'disk' => 'public',
        'mime' => 'image/png',
    ]);

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}/images/{$image->id}", [
        'path' => '../../.env',
        'disk' => 'local',
        'mime' => 'application/x-php',
        'is_primary' => true,
    ])->assertOk()
        ->assertJsonPath('data.mime', 'image/png');

    $fresh = $image->fresh();

    expect($fresh->path)->toBe('catalog/products/1/real.png')
        ->and($fresh->disk)->toBe('public')
        ->and($fresh->mime)->toBe('image/png');
});

it('deletes an image row and its file', function () {
    $product = Product::factory()->create();
    $image = ProductImage::factory()->create(['product_id' => $product->id]);

    Storage::disk('public')->put($image->path, 'bytes');

    $this->spa()->deleteJson("/api/v1/admin/products/{$product->id}/images/{$image->id}")
        ->assertOk()
        ->assertJsonPath('data', null);

    $this->assertSoftDeleted('product_images', ['id' => $image->id]);
    Storage::disk('public')->assertMissing($image->path);
});

it('keeps a file another image row still points at', function () {
    // §11: "Do not delete a file that is still referenced elsewhere." The check
    // includes trashed rows, because two records sharing one key is a situation
    // to survive, not one to corrupt — and the row being deleted is itself
    // still a row at that moment.
    $product = Product::factory()->create();
    $shared = 'catalog/products/shared.png';

    Storage::disk('public')->put($shared, 'bytes');

    $first = ProductImage::factory()->create(['product_id' => $product->id, 'path' => $shared]);
    $second = ProductImage::factory()->create(['product_id' => $product->id, 'path' => $shared]);

    $this->spa()->deleteJson("/api/v1/admin/products/{$product->id}/images/{$first->id}")->assertOk();
    Storage::disk('public')->assertExists($shared);

    $this->spa()->deleteJson("/api/v1/admin/products/{$product->id}/images/{$second->id}")->assertOk();
    Storage::disk('public')->assertMissing($shared);
});

it('falls back to the next image when the primary one is deleted', function () {
    $product = Product::factory()->active()->create(['slug' => 'shirt']);
    ProductVariant::factory()->forProduct($product)->create();

    $primary = ProductImage::factory()->atPosition(0)->primary()->create(['product_id' => $product->id]);
    $next = ProductImage::factory()->atPosition(1)->create(['product_id' => $product->id]);

    $this->spa()->deleteJson("/api/v1/admin/products/{$product->id}/images/{$primary->id}")->assertOk();

    $this->forgetGuards();

    $this->getJson('/api/v1/products/shirt')
        ->assertOk()
        ->assertJsonCount(1, 'data.images')
        ->assertJsonPath('data.images.0.id', $next->id);
});

it('404s an image that belongs to another product', function () {
    $mine = Product::factory()->create();
    $theirs = Product::factory()->create();
    $theirImage = ProductImage::factory()->create(['product_id' => $theirs->id]);

    $this->spa()->patchJson("/api/v1/admin/products/{$mine->id}/images/{$theirImage->id}", [
        'alt_text' => 'Hijacked',
    ])->assertStatus(404);

    expect($theirImage->fresh()->alt_text)->not->toBe('Hijacked');
});
