<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\File;

it('reads release metadata from release.json in admin health endpoint', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $releaseFile = base_path('release.json');
    File::put($releaseFile, json_encode([
        'version' => '1.0.0-rc1',
        'git_sha' => 'abc1234',
        'built_at' => '2026-10-28T12:00:00Z',
    ]));

    try {
        $response = $this->actingAs($admin)
            ->getJson('/api/v1/admin/health')
            ->assertStatus(200);

        expect($response->json('data.release.version'))->toBe('1.0.0-rc1')
            ->and($response->json('data.release.git_sha'))->toBe('abc1234');
    } finally {
        File::delete($releaseFile);
    }
});
