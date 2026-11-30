<?php

use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

/*
 * Phase 3 ships no admin features, so the `role` middleware has no production
 * route to sit on yet. These two throwaway routes are the stand-ins.
 *
 * The `api` group is part of the stack on purpose: without it Sanctum's stateful
 * session middleware never runs, and the guard would be answering from whatever
 * the test container happens to have in memory rather than from the session.
 */
beforeEach(function () {
    Route::middleware(['api', 'auth:sanctum', 'role:admin'])
        ->get('/api/v1/_test/admin-only', fn () => ApiResponse::success(['reachable' => true]));

    Route::middleware(['api', 'auth:sanctum', 'role:admin,support'])
        ->get('/api/v1/_test/staff', fn () => ApiResponse::success(['reachable' => true]));
});

it('lets an admin through an admin-only route', function () {
    $this->signIn(User::factory()->admin()->create(['password' => 'correct-horse-1']));
    $this->forgetGuards();

    $this->spa()->getJson('/api/v1/_test/admin-only')
        ->assertOk()
        ->assertJsonPath('data.reachable', true);
});

it('turns a customer away from an admin-only route', function () {
    $this->signIn($this->customer());
    $this->forgetGuards();

    $this->spa()->getJson('/api/v1/_test/admin-only')
        ->assertStatus(403)
        ->assertExactJson([
            'success' => false,
            'data' => null,
            'meta' => [],
            'errors' => [
                [
                    'code' => 'FORBIDDEN',
                    'message' => 'You are not allowed to perform this action.',
                    'field' => null,
                ],
            ],
        ]);
});

it('turns support away from an admin-only route', function () {
    $this->signIn(User::factory()->support()->create(['password' => 'correct-horse-1']));
    $this->forgetGuards();

    $this->spa()->getJson('/api/v1/_test/admin-only')->assertStatus(403);
});

it('lets support through where support is allowed', function () {
    $this->signIn(User::factory()->support()->create(['password' => 'correct-horse-1']));
    $this->forgetGuards();

    $this->spa()->getJson('/api/v1/_test/staff')
        ->assertOk()
        ->assertJsonPath('data.reachable', true);
});

it('lets an admin through a route that also allows support', function () {
    $this->signIn(User::factory()->admin()->create(['password' => 'correct-horse-1']));
    $this->forgetGuards();

    $this->spa()->getJson('/api/v1/_test/staff')->assertOk();
});

it('turns a guest away from a role-gated route', function () {
    $this->spa()->getJson('/api/v1/_test/admin-only')
        ->assertStatus(401)
        ->assertJsonPath('errors.0.code', 'UNAUTHENTICATED');
});
