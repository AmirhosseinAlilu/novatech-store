<?php

namespace App\Actions\Questions;

use App\Models\Product;
use App\Models\Question;
use App\Support\Text\LinkDetector;
use App\Support\Text\UserTextSanitizer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A customer asking a question on a product.
 *
 * `body_hash` is the dedupe key — the same question asked twice, whether
 * by accident or by a double-click, is a unique violation at the database
 * level, not a guess at similarity.
 */
final class SubmitQuestionAction
{
    /**
     * @param  array{body: string}  $data
     */
    public function execute(\App\Models\User $user, Product $product, array $data): Question
    {
        if ($product->status->value !== 'active' || $product->deleted_at !== null) {
            throw ValidationException::withMessages(['product' => ['not_found']]);
        }

        $body = UserTextSanitizer::clean($data['body']);

        if (config('shop.questions.reject_links') && LinkDetector::contains($body)) {
            throw ValidationException::withMessages(['body' => ['contains_links']]);
        }

        $bodyHash = UserTextSanitizer::hash($body);

        try {
            return DB::transaction(function () use ($user, $product, $body, $bodyHash): Question {
                return Question::create([
                    'product_id' => $product->id,
                    'user_id' => $user->id,
                    'body' => $body,
                    'body_hash' => $bodyHash,
                    'status' => 'pending',
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw new \Symfony\Component\HttpKernel\Exception\ConflictHttpException('duplicate_question');
        }
    }
}
