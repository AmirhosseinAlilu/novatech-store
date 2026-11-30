<?php

use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function ask(array $overrides = [], ?User $user = null, ?\App\Models\Product $product = null)
{
    $product ??= reviewableProduct();
    $user ??= User::factory()->create();
    test()->actingAs($user, 'web');
    return test()->postJson("/api/v1/products/{$product->slug}/questions", array_merge([
        'body' => 'Is this item water resistant?',
    ], $overrides));
}

// —— submit ————————————————————————————————————————————————————————

it('requires authentication', function () {
    $product = reviewableProduct();
    $this->postJson("/api/v1/products/{$product->slug}/questions", ['body' => 'Question?'])->assertUnauthorized();
});

it('creates a pending question', function () {
    $product = reviewableProduct();
    ask(product: $product)->assertCreated()
        ->assertJsonPath('data.status', 'pending');
});

it('rejects a short body', function () {
    ask(['body' => 'hi'])->assertUnprocessable();
});

it('rejects a body over the max', function () {
    ask(['body' => str_repeat('question ', 200)])->assertUnprocessable();
});

it('rejects a body carrying a link', function () {
    ask(['body' => 'This item is cheaper on shop.com right now'])->assertUnprocessable();
});

it('refuses a duplicate question', function () {
    $product = reviewableProduct();
    $user = User::factory()->create();
    ask(user: $user, product: $product)->assertCreated();
    ask(user: $user, product: $product)->assertConflict();
});

// —— public list ———————————————————————————————————————————————————

it('shows only approved questions', function () {
    $product = reviewableProduct();
    \App\Models\Question::factory()->forProduct($product)->approved()->create();
    \App\Models\Question::factory()->forProduct($product)->pending()->create();

    $this->getJson("/api/v1/products/{$product->slug}/questions")
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('filters to answered questions', function () {
    $product = reviewableProduct();
    $answered = \App\Models\Question::factory()->forProduct($product)->approved()->create(['answered_at' => now()]);
    $unanswered = \App\Models\Question::factory()->forProduct($product)->approved()->create();

    $this->getJson("/api/v1/products/{$product->slug}/questions?answered=1")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $answered->id);
});

it('shows answers under the question with "store" as the author', function () {
    $product = reviewableProduct();
    $question = \App\Models\Question::factory()->forProduct($product)->approved()->create();
    $question->answers()->create(['user_id' => User::factory()->admin()->create()->id, 'body' => 'Store official reply']);

    $response = $this->getJson("/api/v1/products/{$product->slug}/questions");

    $response->assertOk()
        ->assertJsonPath('data.0.answers.0.body', 'Store official reply')
        ->assertJsonPath('data.0.answers.0.answered_by', 'store')
        ->assertJsonMissingPath('data.0.answers.0.user');
});

it('exposes only display_name on the question author', function () {
    $product = reviewableProduct();
    \App\Models\Question::factory()->forProduct($product)->approved()->create();

    $this->getJson("/api/v1/products/{$product->slug}/questions")
        ->assertJsonMissingPath('data.0.author.id')
        ->assertJsonMissingPath('data.0.author.email');
});

// —— own questions —————————————————————————————————————————————————

it('lists the caller’s own questions with status', function () {
    $user = User::factory()->create();
    $product = reviewableProduct();
    \App\Models\Question::factory()->forProduct($product)->byUser($user)->pending()->create();
    \App\Models\Question::factory()->create();

    $this->actingAs($user, 'web')
        ->getJson('/api/v1/account/questions')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('deletes the caller’s own question and its answers', function () {
    $user = User::factory()->create();
    $product = reviewableProduct();
    $question = \App\Models\Question::factory()->forProduct($product)->byUser($user)->approved()->create();
    $question->answers()->create(['user_id' => User::factory()->admin()->create()->id, 'body' => 'Reply']);

    $this->actingAs($user, 'web')
        ->deleteJson("/api/v1/questions/{$question->id}")
        ->assertNoContent();

    expect(Question::find($question->id))->toBeNull()
        ->and($question->answers()->count())->toBe(0);
});

it('bounces a stranger’s question delete', function () {
    $question = \App\Models\Question::factory()->create();
    $this->actingAs(User::factory()->create(), 'web');

    $this->deleteJson("/api/v1/questions/{$question->id}")->assertNotFound();
});

// —— moderation & answers ——————————————————————————————————————————

it('lets a moderator approve a question', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin, 'web');
    $question = \App\Models\Question::factory()->pending()->create();

    $this->postJson("/api/v1/admin/questions/{$question->id}/approve")
        ->assertOk()
        ->assertJsonPath('data.status', 'approved');
});

it('requires permission to approve questions', function () {
    $this->actingAs(User::factory()->create(), 'web');
    $question = \App\Models\Question::factory()->pending()->create();

    $this->postJson("/api/v1/admin/questions/{$question->id}/approve")->assertForbidden();
});

it('lets an answerer post an answer and auto-approve', function () {
    $answerer = answerer();
    $question = \App\Models\Question::factory()->pending()->create();

    $this->postJson("/api/v1/admin/questions/{$question->id}/answers", ['body' => 'Store official reply'])
        ->assertCreated();

    $question->refresh();
    expect($question->status->value)->toBe('approved')
        ->and($question->answered_at)->not->toBeNull()
        ->and($question->answers)->toHaveCount(1);
});

it('requires questions.answer to answer', function () {
    $this->actingAs(User::factory()->support()->create(), 'web');
    $question = \App\Models\Question::factory()->pending()->create();

    $this->postJson("/api/v1/admin/questions/{$question->id}/answers", ['body' => 'Reply'])
        ->assertForbidden();
});

it('lets an answerer edit an answer', function () {
    $answerer = answerer();
    $question = \App\Models\Question::factory()->approved()->create();
    $answer = $question->answers()->create(['user_id' => User::factory()->admin()->create()->id, 'body' => 'Old reply']);

    $this->patchJson("/api/v1/admin/answers/{$answer->id}", ['body' => 'Updated reply'])
        ->assertOk();

    expect($answer->refresh()->body)->toBe('Updated reply');
});

it('lets an answerer delete an answer and clears answered_at', function () {
    $answerer = answerer();
    $question = \App\Models\Question::factory()->approved()->create(['answered_at' => now()]);
    $answer = $question->answers()->create(['user_id' => User::factory()->admin()->create()->id, 'body' => 'Reply']);

    $this->deleteJson("/api/v1/admin/answers/{$answer->id}")
        ->assertNoContent();

    expect($question->refresh()->answered_at)->toBeNull();
});

it('writes an audit row on answer', function () {
    $answerer = answerer();
    $question = \App\Models\Question::factory()->pending()->create();

    $this->postJson("/api/v1/admin/questions/{$question->id}/answers", ['body' => 'Reply']);

    expect(\App\Models\AuditLog::where('action', 'question.answer')->where('entity_id', $question->id)->exists())->toBeTrue();
});
