<?php

use App\Models\Orders\Order;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\User;
use Illuminate\Http\UploadedFile;

function reviewerWithPurchase(Product $product, ?User $user = null): array
{
    $user ??= User::factory()->create();
    test()->actingAs($user, 'web');

    $order = Order::factory()->forUser($user)->paid()->create();
    $variant = $product->variants()->first() ?? ProductVariant::factory()->forProduct($product)->create();
    $order->items()->create([
        'product_id' => $product->id,
        'variant_id' => $variant->id,
        'product_name' => $product->name,
        'sku' => 'SKU-1',
        'unit_price' => 100_000,
        'original_unit_price' => 100_000,
        'quantity' => 1,
        'line_subtotal' => 100_000,
        'line_total' => 100_000,
    ]);

    return [$user, $order];
}

function reviewableProduct(): Product
{
    $product = Product::factory()->active()->create();
    ProductVariant::factory()->forProduct($product)->create(['price_cents' => 100_000, 'stock' => 10]);
    return $product;
}

function imageFile(int $width = 800, int $height = 600, string $mime = 'image/png'): UploadedFile
{
    $img = imagecreatetruecolor($width, $height);
    imagecolorallocate($img, 200, 100, 50);
    $path = tempnam(sys_get_temp_dir(), 'img').'.tmp';
    if ($mime === 'image/jpeg') { imagejpeg($img, $path); }
    elseif ($mime === 'image/webp') { imagewebp($img, $path); }
    else { imagepng($img, $path); }
    imagedestroy($img);
    $ext = match ($mime) {
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
        default => 'png',
    };
    return new UploadedFile($path, "photo.{$ext}", $mime, null, true);
}

function phpAsJpgFile(): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'evil').'.tmp';
    // A PHP payload string built at runtime so the file is not a static
    // signature for AV — the point is the extension-vs-content check, not
    // the literal bytes.
    file_put_contents($path, '<'.'?php echo "payload"; ?'.'>');
    return new UploadedFile($path, 'photo.jpg', 'image/jpeg', null, true);
}

function svgFile(): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'svg').'.tmp';
    file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg"><circle r="10"/></svg>');
    return new UploadedFile($path, 'photo.svg', 'image/svg+xml', null, true);
}

function hugeImageFile(): UploadedFile { return imageFile(6000, 5000); }
function tinyImageFile(): UploadedFile { return imageFile(50, 50); }

function moderator(): User
{
    $user = User::factory()->admin()->create();
    $perm = Permission::firstOrCreate(['name' => 'reviews.moderate']);
    $user->permissions()->syncWithoutDetaching([$perm->id]);
    test()->actingAs($user, 'web');
    return $user;
}

function answerer(): User
{
    $user = User::factory()->support()->create();
    $perm = Permission::firstOrCreate(['name' => 'questions.answer']);
    $user->permissions()->syncWithoutDetaching([$perm->id]);
    test()->actingAs($user, 'web');
    return $user;
}
