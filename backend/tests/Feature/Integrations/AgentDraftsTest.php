<?php

use App\Enums\ApiClientScope;
use App\Models\Integrations\ApiClient;
use App\Models\Integrations\AgentDraft;
use App\Models\Product;
use App\Models\Question;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(\App\Services\Settings\SettingService::class)->set('integrations.enabled', true);
});

it('creates human-approved draft and never self-executes against domain target', function () {
    $client = ApiClient::factory()->create([
        'scopes' => [ApiClientScope::DraftsWrite->value],
    ]);
    $key = 'shk_testing_' . $client->key_id . '_secret123';
    $client->secret_hash = hash('sha256', 'secret123');
    $client->save();

    $product = Product::factory()->create(['name' => 'Headphones']);
    $user = User::factory()->create();

    $question = Question::factory()->create([
        'product_id' => $product->id,
        'user_id' => $user->id,
        'body' => 'Does it include a 3.5mm audio adapter cable?',
        'status' => 'pending',
        'answered_at' => null,
    ]);

    $response = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->postJson('/api/v1/agent/drafts', [
            'type' => 'answer',
            'target_type' => 'question',
            'target_id' => $question->id,
            'content' => ['text' => 'Yes, a 3.5mm audio adapter cable is included in the box.'],
            'confidence' => 0.95,
            'reasoning' => 'Verified from the in-the-box accessories catalog specification.',
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.draft.type', 'answer')
        ->assertJsonPath('data.draft.status', 'pending');

    // Verify draft was stored in agent_drafts
    $draft = AgentDraft::where('target_id', $question->id)->first();
    expect($draft)->not->toBeNull()
        ->and($draft->status)->toBe('pending')
        ->and($draft->confidence)->toBe(0.95);

    // CRITICAL: Verify question was NOT auto-answered or auto-approved
    $question->refresh();
    expect($question->answered_at)->toBeNull()
        ->and($question->status->value)->toBe('pending')
        ->and($question->answers()->count())->toBe(0);
});

it('rejects draft creation when target entity does not exist', function () {
    $client = ApiClient::factory()->create([
        'scopes' => [ApiClientScope::DraftsWrite->value],
    ]);
    $key = 'shk_testing_' . $client->key_id . '_secret123';
    $client->secret_hash = hash('sha256', 'secret123');
    $client->save();

    $response = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->postJson('/api/v1/agent/drafts', [
            'type' => 'answer',
            'target_type' => 'question',
            'target_id' => 999999, // non-existent
            'content' => ['text' => 'Answer text'],
        ]);

    $response->assertUnprocessable()
        ->assertJsonPath('errors.0.field', 'target_id');
});

it('rejects draft creation without drafts:write scope', function () {
    $client = ApiClient::factory()->create([
        'scopes' => [ApiClientScope::CatalogRead->value],
    ]);
    $key = 'shk_testing_' . $client->key_id . '_secret123';
    $client->secret_hash = hash('sha256', 'secret123');
    $client->save();

    $response = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->postJson('/api/v1/agent/drafts', [
            'type' => 'answer',
            'target_type' => 'question',
            'target_id' => 1,
            'content' => ['text' => 'Test draft'],
        ]);

    $response->assertForbidden();
});
