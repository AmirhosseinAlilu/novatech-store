<?php

namespace App\Actions\Auth;

use App\Models\User;

/**
 * Change the password of the signed-in user.
 *
 * The current password is verified by ChangePasswordRequest's `current_password`
 * rule, so this action is only reached by a user who proved they still know it.
 *
 * Signing other devices out needs no code here. Sanctum's AuthenticateSession
 * stores an HMAC of the password hash inside each session and re-stores it after
 * every response: the current session picks up the new hash automatically, while
 * every other device still holds the old one, fails the check on its next
 * request, and is logged out. See docs/architecture/backend.md.
 */
final class ChangeUserPassword
{
    public function execute(User $user, string $newPassword): void
    {
        // Plaintext: the `hashed` cast on User does the hashing.
        $user->password = $newPassword;
        $user->save();

        // Sessions are handled above; API tokens are not, because they carry no
        // password hash. Phase 3 issues none for the web app, but a token handed
        // out later must not outlive the password it was issued against.
        $user->tokens()->delete();
    }
}
