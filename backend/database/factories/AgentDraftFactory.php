<?php

namespace Database\Factories;

use App\Models\Integrations\ApiClient;
use App\Models\Integrations\AgentDraft;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AgentDraft>
 */
class AgentDraftFactory extends Factory
{
    protected $model = AgentDraft::class;

    public function definition(): array
    {
        return [
            'client_id' => ApiClient::factory(),
            'type' => 'answer',
            'target_type' => 'question',
            'target_id' => 1,
            'content' => ['text' => 'This product comes with an 18-month manufacturer warranty and verified original packaging.'],
            'confidence' => 0.95,
            'reasoning' => 'Extracted directly from product technical specifications',
            'status' => 'pending',
            'reviewed_by' => null,
            'reviewed_at' => null,
            'rejection_reason' => null,
            'action_taken' => null,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn () => [
            'status' => 'approved',
            'reviewed_at' => now(),
            'action_taken' => ['action' => 'answer_created'],
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn () => [
            'status' => 'rejected',
            'reviewed_at' => now(),
            'rejection_reason' => 'Inaccurate product specification.',
        ]);
    }
}
