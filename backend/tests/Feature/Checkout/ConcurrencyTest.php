<?php

/*
|--------------------------------------------------------------------------
| The last-unit race
|--------------------------------------------------------------------------
|
| Two customers checking out the same variant whose stock covers only one
| of them. This test does not fake concurrency with sequential calls — it
| spawns two real PHP processes hitting the real MySQL the suite runs
| against, because the guarantee being proven (the inventory lock
| serialises the two writers) only exists in a database that actually
| locks.
|
| Because RefreshDatabase wraps the test in a transaction, the fixture
| rows would be invisible to the child processes. The fixture is committed
| before the race and every row it wrote is deleted after, so the test
| still leaves the database clean.
|
| Skipped unless `CHECKOUT_CONCURRENCY=1`, so the default suite stays fast.
|
*/

use App\Models\Cart;
use App\Models\Orders\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

uses(RefreshDatabase::class);

it('only one of two racing checkouts wins the last unit', function () {
    if (getenv('CHECKOUT_CONCURRENCY') !== '1') {
        $this->markTestSkipped('Set CHECKOUT_CONCURRENCY=1 to run the real two-process race.');
    }

    // This test writes fixture rows and commits them, so it owns full cleanup
    // across every table touched by setup, checkout, observers, and child processes.
    $existingProvinceIds = DB::table('provinces')->pluck('id')->all();
    $existingCityIds = DB::table('cities')->pluck('id')->all();
    $existingShippingIds = DB::table('shipping_methods')->pluck('id')->all();
    $existingCouponIds = DB::table('coupons')->pluck('id')->all();

    $product = null;
    $variant = null;
    $createdUserIds = [];
    $createdOrderIds = [];

    try {
        checkoutWorld();
        [$product, $variant] = checkoutBuyable(1_000_000, 1);

        $u1 = User::factory()->create();
        $u2 = User::factory()->create();
        $createdUserIds = [$u1->id, $u2->id];
        $a1 = checkoutAddress($u1);
        $a2 = checkoutAddress($u2);

        foreach ([$u1, $u2] as $u) {
            $cart = Cart::create(['user_id' => $u->id]);
            $cart->items()->create(['variant_id' => $variant->id, 'quantity' => 1, 'price_at_add' => 1_000_000]);
        }

        // Commit the fixture so the child processes can see it — the test's
        // outer transaction would otherwise hide everything we just wrote.
        DB::commit();
        // RefreshDatabase tracks the transaction level; begin a new one so
        // the teardown rollback still has something to roll back.
        DB::beginTransaction();

        $script = <<<'PHP'
            <?php
            require __DIR__.'/../../../vendor/autoload.php';
            $app = require __DIR__.'/../../../bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
            $kernel->bootstrap();

            $user = \App\Models\User::findOrFail((int) $argv[1]);
            $address = \App\Models\Address::where('user_id', $user->id)->firstOrFail();

            try {
                $result = $app->make(\App\Actions\Checkout\PlaceOrderAction::class)->execute($user, [
                    'address_id' => $address->id,
                    'shipping_method_code' => 'std',
                    'expected_total' => 1_050_000,
                    'idempotency_key' => $argv[2],
                ]);
                echo "OK:{$result['order']->id}\n";
            } catch (\Throwable $e) {
                echo "FAIL:".get_class($e).": ".$e->getMessage()."\n";
            }
        PHP;

        $scriptPath = storage_path('framework/testing/race.php');
        if (! is_dir(dirname($scriptPath))) {
            mkdir(dirname($scriptPath), 0755, true);
        }
        file_put_contents($scriptPath, $script);

        $env = [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => (string) config('database.connections.mysql.host', '127.0.0.1'),
            'DB_PORT' => (string) config('database.connections.mysql.port', '3306'),
            'DB_DATABASE' => (string) config('database.connections.mysql.database', 'shop_testing'),
            'DB_USERNAME' => (string) config('database.connections.mysql.username', 'root'),
            'DB_PASSWORD' => (string) config('database.connections.mysql.password', ''),
            'BCRYPT_ROUNDS' => '4',
            'SEARCH_ENGINE' => 'database',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'SANCTUM_STATEFUL_DOMAINS' => 'localhost,localhost:5173',
            'PATH' => getenv('PATH'),
            'SystemRoot' => getenv('SystemRoot'),
            'WINDIR' => getenv('WINDIR'),
        ];

        $p1 = new Process([PHP_BINARY, $scriptPath, $u1->id, (string) Str::uuid()], base_path(), $env, null, 60);
        $p2 = new Process([PHP_BINARY, $scriptPath, $u2->id, (string) Str::uuid()], base_path(), $env, null, 60);

        $p1->start();
        $p2->start();
        $p1->wait();
        $p2->wait();

        $o1 = trim($p1->getOutput().$p1->getErrorOutput());
        $o2 = trim($p2->getOutput().$p2->getErrorOutput());
        fwrite(STDERR, "P1: $o1\nP2: $o2\n");

        $createdOrderIds = Order::pluck('id')->all();

        // Exactly one succeeded — the other got a validation error, never a
        // duplicated order or a leaked reservation.
        expect(Order::count())->toBe(1)
            ->and($variant->refresh()->reserved)->toBe(1);
    } finally {
        // Undo the post-commit transaction we opened for RefreshDatabase's
        // teardown so hard deletes execute directly and leave shop_testing clean.
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        $orderIdsToDelete = $createdOrderIds;
        if ($createdUserIds !== []) {
            $orderIdsToDelete = array_values(array_unique(array_merge(
                $orderIdsToDelete,
                DB::table('orders')->whereIn('user_id', $createdUserIds)->pluck('id')->all(),
            )));
            DB::table('notifications')
                ->where('notifiable_type', User::class)
                ->whereIn('notifiable_id', $createdUserIds)
                ->delete();
        }

        if ($variant !== null) {
            DB::table('inventory_transactions')->where('variant_id', $variant->id)->delete();
        }

        if ($orderIdsToDelete !== []) {
            DB::table('order_items')->whereIn('order_id', $orderIdsToDelete)->delete();
            DB::table('orders')->whereIn('id', $orderIdsToDelete)->delete();
        }

        if ($createdUserIds !== []) {
            $cartIds = DB::table('carts')->whereIn('user_id', $createdUserIds)->pluck('id')->all();
            if ($cartIds !== []) {
                DB::table('cart_items')->whereIn('cart_id', $cartIds)->delete();
            }
            DB::table('carts')->whereIn('user_id', $createdUserIds)->delete();
            DB::table('addresses')->whereIn('user_id', $createdUserIds)->delete();
            DB::table('users')->whereIn('id', $createdUserIds)->delete();
        }

        if ($variant !== null) {
            DB::table('product_variants')->where('id', $variant->id)->delete();
        }

        if ($product !== null) {
            DB::table('search_index_outbox')
                ->whereIn('entity', ['product', 'products'])
                ->where('entity_id', $product->id)
                ->delete();
            DB::table('products')->where('id', $product->id)->delete();
        }

        $newShippingIds = DB::table('shipping_methods')->whereNotIn('id', $existingShippingIds)->pluck('id')->all();
        $newProvinceIds = DB::table('provinces')->whereNotIn('id', $existingProvinceIds)->pluck('id')->all();
        $newCityIds = DB::table('cities')->whereNotIn('id', $existingCityIds)->pluck('id')->all();
        $newCouponIds = DB::table('coupons')->whereNotIn('id', $existingCouponIds)->pluck('id')->all();

        if ($newShippingIds !== [] || $newProvinceIds !== []) {
            DB::table('province_shipping_method')
                ->when($newShippingIds !== [], fn ($q) => $q->orWhereIn('shipping_method_id', $newShippingIds))
                ->when($newProvinceIds !== [], fn ($q) => $q->orWhereIn('province_id', $newProvinceIds))
                ->delete();
        }
        if ($newCityIds !== []) {
            DB::table('cities')->whereIn('id', $newCityIds)->delete();
        }
        if ($newProvinceIds !== []) {
            DB::table('provinces')->whereIn('id', $newProvinceIds)->delete();
        }
        if ($newShippingIds !== []) {
            DB::table('shipping_methods')->whereIn('id', $newShippingIds)->delete();
        }
        if ($newCouponIds !== []) {
            DB::table('coupons')->whereIn('id', $newCouponIds)->delete();
        }

        DB::beginTransaction();
    }
});
