<?php

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\User;
use App\Services\ImageProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    Storage::fake('public');
});

it('rejects svg uploads due to potential embedded javascript/xss risks', function () {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"><script>alert(1)</script></svg>';
    $file = UploadedFile::fake()->createWithContent('malicious.svg', $svg);

    $processor = new ImageProcessor();

    expect(fn () => $processor->process($file, 'blog', 'image'))
        ->toThrow(ValidationException::class);
});

it('rejects polyglot files disguised as images with php payloads', function () {
    // File starting with GIF89a header but containing executable php code
    $polyglot = "GIF89a\x01\x00\x01\x00\x80\x00\x00\xff\xff\xff\x00\x00\x00!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;<?php phpinfo(); ?>";
    $file = UploadedFile::fake()->createWithContent('exploit.jpg', $polyglot);

    $processor = new ImageProcessor();

    expect(fn () => $processor->process($file, 'blog', 'image'))
        ->toThrow(ValidationException::class);
});

it('rejects decompression bomb images with excessive pixel dimensions', function () {
    $file = UploadedFile::fake()->image('bomb.jpg', 6000, 6000); // 36,000,000 pixels > 25,000,000 max_pixels

    $processor = new ImageProcessor();

    expect(fn () => $processor->process($file, 'blog', 'image'))
        ->toThrow(ValidationException::class);
});

it('neutralizes double-extension files by generating random server-side names', function () {
    $file = UploadedFile::fake()->image('backdoor.php.png', 400, 400);

    $processor = new ImageProcessor();
    $result = $processor->process($file, 'blog', 'image');

    expect($result['path'])->not->toContain('.php')
        ->and($result['path'])->toMatch('#^blog/[a-zA-Z0-9]{40}\.(webp|jpg)$#');

    Storage::disk('public')->assertExists($result['path']);
});

it('prunes orphaned files and preserves referenced files via storage:prune-orphans', function () {
    $disk = Storage::disk('public');

    // 1. Create a referenced file
    $category = BlogCategory::create(['name' => 'News', 'slug' => 'news']);
    $post = BlogPost::create([
        'title' => 'Valid Blog Post',
        'slug' => 'valid-post',
        'excerpt' => 'Short summary',
        'blocks' => [],
        'category_id' => $category->id,
        'author_id' => $this->user->id,
        'featured_image_path' => 'blog/valid-featured.webp',
        'status' => 'published',
        'published_at' => now(),
    ]);

    $disk->put('blog/valid-featured.webp', 'image-bytes-valid');

    // 2. Create an orphaned file (no DB reference)
    $disk->put('blog/orphan-leftover.webp', 'image-bytes-orphan');

    expect($disk->exists('blog/valid-featured.webp'))->toBeTrue()
        ->and($disk->exists('blog/orphan-leftover.webp'))->toBeTrue();

    // 3. Dry run should report but not delete
    $this->artisan('storage:prune-orphans', ['--dry-run' => true])
        ->expectsOutputToContain('orphan-leftover.webp')
        ->assertSuccessful();

    expect($disk->exists('blog/orphan-leftover.webp'))->toBeTrue();

    // 4. Actual execution deletes orphan and keeps referenced file
    $this->artisan('storage:prune-orphans')
        ->expectsOutputToContain('Deleted orphan: blog/orphan-leftover.webp')
        ->assertSuccessful();

    expect($disk->exists('blog/orphan-leftover.webp'))->toBeFalse()
        ->and($disk->exists('blog/valid-featured.webp'))->toBeTrue();
});
