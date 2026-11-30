<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A staff member answered a customer question.
 */
final class QuestionAnswered implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly int $questionId,
        public readonly int $answerId,
        public readonly int $userId,
        public readonly int $productId,
    ) {}
}
