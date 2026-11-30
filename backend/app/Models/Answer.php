<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A staff answer to a customer question.
 *
 * `user_id` is the staff member — the API never exposes them; the public
 * output answers "store" as the author.
 */
class Answer extends Model
{
    /** @use HasFactory<\Database\Factories\AnswerFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'question_id',
        'user_id',
        'body',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'question_id' => 'integer',
            'user_id' => 'integer',
        ];
    }

    /** @return BelongsTo<Question, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
