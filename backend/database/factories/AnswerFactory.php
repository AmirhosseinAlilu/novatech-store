<?php

namespace Database\Factories;

use App\Models\Answer;
use App\Models\Question;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Answer>
 */
class AnswerFactory extends Factory
{
    /** @var class-string<Answer> */
    protected $model = Answer::class;

    /**
     * A staff reply to a question.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'question_id' => Question::factory()->approved(),
            'user_id' => User::factory()->support(),
            'body' => 'Sample support reply for product inquiry.',
        ];
    }
}
