<?php

namespace App\Support\Text;

/**
 * The privacy-preserving public name for a user.
 *
 * "First name + last initial" is what a review card or question shows —
 * "John D.", never a full name, an email, or an id. An empty or
 * whitespace-only name falls back to "Customer".
 */
final class PublicName
{
    /**
     * The display name for a user.
     *
     * @param  object{name: string}  $user  anything with a `name` property
     */
    public static function for(object $user): string
    {
        $name = trim((string) $user->name);

        if ($name === '') {
            return 'Customer';
        }

        $parts = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($parts) === 1) {
            return $parts[0];
        }

        // First name + the first character of the last name — enough for
        // "which John is this" without leaking a surname.
        $first = $parts[0];
        $lastInitial = mb_substr(end($parts), 0, 1);

        return "{$first} {$lastInitial}.";
    }
}
