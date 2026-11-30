<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function notificationFor(User $user, array $attrs = []): DatabaseNotification
{
    $dataAttrs = [];
    foreach (['read_at'] as $col) {
        if (array_key_exists($col, $attrs)) {
            $dataAttrs[$col] = $attrs[$col];
            unset($attrs[$col]);
        }
    }

    $n = $user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => \App\Notifications\OrderPaidNotification::class,
        'data' => [
            'title' => 'Payment confirmed',
            'body' => 'Your order payment succeeded.',
            'url' => '/orders/TEST1',
            'order_number' => 'TEST1',
            'dedupe_key' => 'test.'.Str::random(8),
            ...$attrs,
        ],
    ]);

    if ($dataAttrs !== []) {
        $n->update($dataAttrs);
    }

    return $n;
}

// —— auth & ownership ——————————————————————————————————————————————

it('requires authentication', function () {
    $this->getJson('/api/v1/notifications')->assertUnauthorized();
    $this->getJson('/api/v1/notifications/unread-count')->assertUnauthorized();
    $this->postJson('/api/v1/notifications/x/read')->assertUnauthorized();
    $this->postJson('/api/v1/notifications/read-all')->assertUnauthorized();
    $this->deleteJson('/api/v1/notifications/x')->assertUnauthorized();
});

it('lists only the caller’s notifications', function () {
    $me = User::factory()->create();
    $other = User::factory()->create();
    $this->actingAs($me, 'web');

    notificationFor($me);
    notificationFor($other);

    $this->getJson('/api/v1/notifications')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('filters to unread only', function () {
    $user = User::factory()->create();
    $this->actingAs($user, 'web');

    notificationFor($user, ['read_at' => now()]);
    notificationFor($user);

    $this->getJson('/api/v1/notifications?unread=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.read_at', null);
});

it('returns the unread count', function () {
    $user = User::factory()->create();
    $this->actingAs($user, 'web');

    notificationFor($user);
    notificationFor($user);
    notificationFor($user, ['read_at' => now()]);

    $this->getJson('/api/v1/notifications/unread-count')
        ->assertOk()
        ->assertJsonPath('data.count', 2);
});

it('marks one notification read, idempotently', function () {
    $user = User::factory()->create();
    $this->actingAs($user, 'web');
    $n = notificationFor($user);

    $this->postJson("/api/v1/notifications/{$n->id}/read")->assertNoContent();
    expect($n->refresh()->read_at)->not->toBeNull();

    $this->postJson("/api/v1/notifications/{$n->id}/read")->assertNoContent();
});

it('marks all own notifications read', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $this->actingAs($user, 'web');

    notificationFor($user);
    notificationFor($user);
    notificationFor($other);

    $this->postJson('/api/v1/notifications/read-all')->assertNoContent();

    expect($user->unreadNotifications()->count())->toBe(0)
        ->and($other->unreadNotifications()->count())->toBe(1);
});

it('deletes a notification, idempotently', function () {
    $user = User::factory()->create();
    $this->actingAs($user, 'web');
    $n = notificationFor($user);

    $this->deleteJson("/api/v1/notifications/{$n->id}")->assertNoContent();
    expect(DatabaseNotification::find($n->id))->toBeNull();

    $this->deleteJson("/api/v1/notifications/{$n->id}")->assertNotFound();
});

it('returns 404 for a stranger’s notification', function () {
    $me = User::factory()->create();
    $other = User::factory()->create();
    $this->actingAs($me, 'web');
    $n = notificationFor($other);

    $this->postJson("/api/v1/notifications/{$n->id}/read")->assertNotFound();
    $this->deleteJson("/api/v1/notifications/{$n->id}")->assertNotFound();
});

it('never exposes a malicious url', function () {
    $user = User::factory()->create();
    $this->actingAs($user, 'web');
    $n = notificationFor($user, ['url' => 'https://evil.example/steal']);

    $response = $this->getJson('/api/v1/notifications');

    $response->assertOk();
    expect($response->json('data.0.url'))->toBeNull();
});

it('keeps a relative url', function () {
    $user = User::factory()->create();
    $this->actingAs($user, 'web');
    notificationFor($user, ['url' => '/orders/ABC123']);

    $this->getJson('/api/v1/notifications')
        ->assertJsonPath('data.0.url', '/orders/ABC123');
});
