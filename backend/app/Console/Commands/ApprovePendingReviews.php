<?php

namespace App\Console\Commands;

use App\Enums\QuestionStatus;
use App\Enums\ReviewStatus;
use App\Actions\Questions\ModerateQuestionAction;
use App\Actions\Reviews\ModerateReviewAction;
use App\Models\Question;
use App\Models\Review;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Approve everything in the moderation queue — a dev-only helper that
 * lets a developer see the public list without a moderation UI.
 *
 * The `reviews:approve-pending` command exists because the admin UI is a
 * Phase 12 concern, but the public list is not — a developer who has
 * seeded content needs a way to push it through the queue before the UI
 * exists.
 *
 * It MUST refuse to run in production: approving unseen content on a live
 * shop is a business decision, not a convenience.
 */
final class ApprovePendingReviews extends Command
{
    /** @var string */
    protected $signature = 'reviews:approve-pending {--questions : Also approve pending questions}';

    /** @var string */
    protected $description = 'Approve all pending reviews (and optionally questions) — dev only';

    public function handle(ModerateReviewAction $moderateReview, ModerateQuestionAction $moderateQuestion): int
    {
        if (app()->environment('production')) {
            $this->error('Refusing to approve content in production.');
            return self::FAILURE;
        }

        $admin = User::where('role', 'admin')->first();
        if ($admin === null) {
            $this->error('No admin user found to act as the moderator.');
            return self::FAILURE;
        }

        $reviews = Review::query()->where('status', ReviewStatus::Pending)->get();
        foreach ($reviews as $review) {
            $moderateReview->approve($review, $admin);
            $this->line("  approved review #{$review->id}");
        }

        $this->info("Approved {$reviews->count()} pending reviews.");

        if ($this->option('questions')) {
            $questions = Question::query()->where('status', QuestionStatus::Pending)->get();
            foreach ($questions as $question) {
                $moderateQuestion->approve($question, $admin);
                $this->line("  approved question #{$question->id}");
            }
            $this->info("Approved {$questions->count()} pending questions.");
        }

        return self::SUCCESS;
    }
}
