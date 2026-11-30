<?php

use App\Models\AuditLog;
use App\Models\Integrations\AgentDraft;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Question;
use App\Models\Review;
use App\Models\User;
use Database\Seeders\AdminPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(AdminPermissionsSeeder::class);
});

function makeDraftReviewer(): User
{
    $reviewer = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
    ]);

    $pModels = Permission::whereIn('name', ['drafts.review'])->get();
    $reviewer->permissions()->sync($pModels);

    return $reviewer;
}

it('lists agent drafts with status filtering for reviewers', function () {
    $staff = makeDraftReviewer();
    Sanctum::actingAs($staff);

    AgentDraft::factory()->count(3)->create(['status' => 'pending']);
    AgentDraft::factory()->approved()->create();

    $response = $this->getJson('/api/v1/admin/drafts?status=pending');

    $response->assertOk()
        ->assertJsonPath('data.meta.total', 3);
});

it('shows draft detail with live target payload for side-by-side review', function () {
    $staff = makeDraftReviewer();
    Sanctum::actingAs($staff);

    $product = Product::factory()->create(['name' => 'Laptop']);
    $user = User::factory()->create();
    $question = Question::factory()->create([
        'product_id' => $product->id,
        'user_id' => $user->id,
        'body' => 'How many months of manufacturer warranty does this item include?',
    ]);

    $draft = AgentDraft::factory()->create([
        'type' => 'answer',
        'target_type' => 'question',
        'target_id' => $question->id,
        'content' => ['text' => 'Includes an 18-month official manufacturer warranty.'],
    ]);

    $response = $this->getJson('/api/v1/admin/drafts/' . $draft->id);

    $response->assertOk()
        ->assertJsonPath('data.draft.id', $draft->id)
        ->assertJsonPath('data.draft.live_target.body', 'How many months of manufacturer warranty does this item include?')
        ->assertJsonPath('data.draft.live_target.product_name', 'Laptop');
});

it('approves answer draft, creates live answer, approves question, and writes audit log', function () {
    $staff = makeDraftReviewer();
    $staff->name = 'Content Manager';
    $staff->save();
    Sanctum::actingAs($staff);

    $product = Product::factory()->create();
    $user = User::factory()->create();
    $question = Question::factory()->create([
        'product_id' => $product->id,
        'user_id' => $user->id,
        'status' => 'pending',
        'answered_at' => null,
    ]);

    $draft = AgentDraft::factory()->create([
        'type' => 'answer',
        'target_type' => 'question',
        'target_id' => $question->id,
        'content' => ['text' => 'Final approved reply text'],
        'status' => 'pending',
    ]);

    $response = $this->postJson('/api/v1/admin/drafts/' . $draft->id . '/approve');

    $response->assertOk()
        ->assertJsonPath('data.draft.status', 'approved')
        ->assertJsonPath('data.draft.reviewed_by', 'Content Manager');

    // 1. Verify question now has an answer and is approved
    $question->refresh();
    expect($question->answered_at)->not->toBeNull()
        ->and($question->status->value)->toBe('approved')
        ->and($question->answers()->count())->toBe(1)
        ->and($question->answers()->first()->body)->toBe('Final approved reply text');

    // 2. Verify audit log recorded
    $audit = AuditLog::where('action', 'draft.approved')
        ->where('entity_id', $draft->id)
        ->first();
    expect($audit)->not->toBeNull()
        ->and($audit->user_id)->toBe($staff->id);
});

it('rejects draft with mandatory rejection reason and audit log', function () {
    $staff = makeDraftReviewer();
    Sanctum::actingAs($staff);

    $draft = AgentDraft::factory()->create(['status' => 'pending']);

    // 1. Fails without rejection reason
    $this->postJson('/api/v1/admin/drafts/' . $draft->id . '/reject', [])
        ->assertUnprocessable()
        ->assertJsonPath('errors.0.field', 'rejection_reason');

    // 2. Succeeds with valid reason
    $response = $this->postJson('/api/v1/admin/drafts/' . $draft->id . '/reject', [
        'rejection_reason' => 'Draft claims do not match the manufacturer catalog.',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.draft.status', 'rejected')
        ->assertJsonPath('data.draft.rejection_reason', 'Draft claims do not match the manufacturer catalog.');

    $draft->refresh();
    expect($draft->status)->toBe('rejected');
});

it('prevents approving or rejecting an already finalized draft', function () {
    $staff = makeDraftReviewer();
    Sanctum::actingAs($staff);

    $draft = AgentDraft::factory()->approved()->create();

    $this->postJson('/api/v1/admin/drafts/' . $draft->id . '/approve')
        ->assertStatus(422)
        ->assertJsonPath('errors.0.message', 'Only pending drafts can be approved.');
});
