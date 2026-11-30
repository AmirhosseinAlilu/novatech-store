<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A named capability — `reviews.moderate`, `questions.answer`, …
 *
 * The dictionary the `can()` check answers from. Admin gets every
 * permission at seed time; staff roles get only the ones their job needs.
 */
class Permission extends Model
{
    /** @var list<string> */
    protected $fillable = ['name'];

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'permission_user');
    }
}
