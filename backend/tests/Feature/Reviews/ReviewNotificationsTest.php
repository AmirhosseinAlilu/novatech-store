<?php

use App\Enums\ModerationReason;
use App\Enums\ReviewStatus;
use App\Events\QuestionAnswered;
use App\Events\ReviewApproved;
use App\Events\ReviewRejected;
use App\Listeners\SendQuestionAnsweredNotification;
use App\Listeners\SendReviewApprovedNotification;
use App\Listeners\SendReviewRejectedNotification;
use App\Models\Question;
use App\Models\Review;
use App\Models\User;
use App\Notifications\QuestionAnsweredNotification;
use App\Notifications\ReviewApprovedNotification;
use App\Notifications\ReviewRejectedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function reviewFor(User $user): Review
{
    $product = reviewableProduct();
    return Review::factory()->forProduct($product)->byUser($user)->pending()->create(['revision' => 1]);
}

it('notifies the author on approve', function () {
    $user = User::factory()->create();
    $review = reviewFor($user);

    app(SendReviewApprovedNotification::class)->handle(
        new ReviewApproved($review->id, $user->id, $review->product_id, $review->revision),
    );

    expect($user->notifications()->where('type', ReviewApprovedNotification::class)->count())->toBe(1);
});

it('notifies the author on reject with the reason label', function () {
    $user = User::factory()->create();
    $review = reviewFor($user);

    app(SendReviewRejectedNotification::class)->handle(
        new ReviewRejected($review->id, $user->id, $review->product_id, 'spam'),
    );

    $n = $user->notifications()->where('type', ReviewRejectedNotification::class)->first();
    expect($n->data['body'])->toContain('Promotional content or spam')
        ->and($n->data['url'])->toBe('/products/'.$review->product->slug.'#reviews');
});

it('notifies the asker on answer', function () {
    $user = User::factory()->create();
    $question = Question::factory()->byUser($user)->approved()->create();
    $answer = $question->answers()->create(['user_id' => User::factory()->admin()->create()->id, 'body' => 'Store answer']);

    app(SendQuestionAnsweredNotification::class)->handle(
        new QuestionAnswered($question->id, $answer->id, $user->id, $question->product_id),
    );

    expect($user->notifications()->where('type', QuestionAnsweredNotification::class)->count())->toBe(1);
});

it('does not duplicate a notification on re-approval', function () {
    $user = User::factory()->create();
    $review = reviewFor($user);

    $notify = fn () => $user->notify(new ReviewApprovedNotification($review));
    $notify();
    $notify();

    expect($user->notifications()->where('type', ReviewApprovedNotification::class)->count())->toBe(1);
});

it('notifies again after an edit bumps the revision', function () {
    $user = User::factory()->create();
    $review = reviewFor($user);

    $user->notify(new ReviewApprovedNotification($review));

    $review->update(['revision' => 2]);
    $user->notify(new ReviewApprovedNotification($review));

    expect($user->notifications()->where('type', ReviewApprovedNotification::class)->count())->toBe(2);
});

it('sends nothing when notifications are disabled', function () {
    config(['shop.notifications.enabled' => false]);
    [$user, $review] = [User::factory()->create(), reviewFor(User::factory()->create())];

    app(SendReviewApprovedNotification::class)->handle(
        new ReviewApproved($review->id, $user->id, $review->product_id, $review->revision),
    );

    expect($user->notifications()->count())->toBe(0);
});

it('mail rendering is English LTR with a relative url', function () {
    $user = User::factory()->create();
    $review = reviewFor($user);
    $review->load('product');

    $mail = (new ReviewApprovedNotification($review))->toMail($user);
    $view = view('emails.review-approved', [
        'review' => $review,
        'url' => 'http://localhost:5173/products/'.$review->product->slug.'#reviews',
    ]);

    $html = (string) $view;
    expect($html)->toContain('dir="ltr"')
        ->toContain('lang="en"')
        ->toContain('Review Approved')
        ->toContain('#reviews')
        ->not->toContain('/reviews/'.$review->id);
});
