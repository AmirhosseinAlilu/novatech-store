<?php

namespace App\Http\Controllers\Api\V1\Agent\Drafts;

use App\Models\Integrations\ApiClient;
use App\Models\Integrations\AgentDraft;
use App\Models\Orders\Order;
use App\Models\Product;
use App\Models\Question;
use App\Models\Review;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class StoreDraftController
{
    private const MAX_CONTENT_BYTES = 16384;

    private const MAX_PENDING_DRAFTS_PER_CLIENT = 200;

    /**
     * POST /api/v1/agent/drafts
     */
    public function __invoke(Request $request): JsonResponse
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');

        $validated = $request->validate([
            'type' => ['required', 'string', 'in:answer,review_triage,product_faq,order_note'],
            'target_type' => ['required', 'string', 'in:question,review,product,order'],
            'target_id' => ['required', 'integer'],
            'content' => ['required'],
            'confidence' => ['nullable', 'numeric', 'between:0.0,1.0'],
            'reasoning' => ['nullable', 'string', 'max:1000'],
        ]);

        $content = is_array($validated['content'])
            ? $validated['content']
            : ['text' => (string) $validated['content']];

        $encodedContent = json_encode($content, JSON_UNESCAPED_UNICODE);
        if ($encodedContent === false || strlen($encodedContent) > self::MAX_CONTENT_BYTES) {
            throw ValidationException::withMessages([
                'content' => ['Draft content exceeds the maximum allowed size (16 KB).'],
            ]);
        }

        $pendingCount = AgentDraft::query()
            ->where('client_id', $client->id)
            ->where('status', 'pending')
            ->count();

        if ($pendingCount >= self::MAX_PENDING_DRAFTS_PER_CLIENT) {
            return ApiResponse::error(
                'draft_queue_full',
                'The pending draft queue limit for this client has been reached.',
                429
            );
        }

        // Validate target existence
        $targetExists = match ($validated['target_type']) {
            'question' => Question::query()->where('id', $validated['target_id'])->exists(),
            'review' => Review::query()->where('id', $validated['target_id'])->exists(),
            'product' => Product::query()->where('id', $validated['target_id'])->exists(),
            'order' => Order::query()->where('id', $validated['target_id'])->exists(),
            default => false,
        };

        if (! $targetExists) {
            throw ValidationException::withMessages([
                'target_id' => ['The specified target entity was not found.'],
            ]);
        }

        $draft = AgentDraft::create([
            'client_id' => $client->id,
            'type' => $validated['type'],
            'target_type' => $validated['target_type'],
            'target_id' => $validated['target_id'],
            'content' => $content,
            'confidence' => $validated['confidence'] ?? 1.0,
            'reasoning' => $validated['reasoning'] ?? null,
            'status' => 'pending',
        ]);

        return ApiResponse::created([
            'draft' => [
                'id' => $draft->id,
                'type' => $draft->type,
                'target_type' => $draft->target_type,
                'target_id' => $draft->target_id,
                'content' => $draft->content,
                'confidence' => $draft->confidence,
                'status' => $draft->status,
                'created_at' => $draft->created_at?->toIso8601ZuluString(),
            ],
        ]);
    }
}
