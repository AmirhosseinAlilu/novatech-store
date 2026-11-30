<?php
use Illuminate\Foundation\Testing\RefreshDatabase;
uses(RefreshDatabase::class);
it('debug', function () {
    dump(app('events')->getListeners(App\Events\OrderPaid::class));
    dump(config('queue.default'));
    $u = App\Models\User::factory()->create();
    $o = App\Models\Orders\Order::factory()->forUser($u)->create();
    App\Events\OrderPaid::dispatch($o->id, $o->number, $u->id, 1);
    dump('notifs='.$u->notifications()->count());
    expect(true)->toBeTrue();
});
