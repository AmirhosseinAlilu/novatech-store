<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Redeem a password reset token.
 *
 * Laravel's broker owns everything security-sensitive here: the token is stored
 * hashed, expires after config('auth.passwords.users.expire') minutes, and is
 * deleted on use so it cannot be replayed. This action only supplies the
 * callback that writes the new password.
 */
final class ResetUserPassword
{
    /**
     * @param  array{email: string, token: string, password: string}  $data
     *
     * @throws ValidationException when the account or token is not resettable
     */
    public function execute(array $data): void
    {
        $status = Password::broker()->reset($data, function (User $user, string $password): void {
            // Plaintext: the `hashed` cast on User does the hashing.
            $user->password = $password;
            $user->setRememberToken(\Illuminate\Support\Str::random(60));
            $user->save();

            // A reset is what someone does when they have lost control of the
            // account. Any token issued before that moment must stop working.
            $user->tokens()->delete();
        });

        if ($status !== Password::PASSWORD_RESET) {
            // INVALID_USER and INVALID_TOKEN share one message. "No account with
            // that address" would let a caller enumerate addresses through the
            // reset endpoint, and the token is the caller's only real proof.
            throw ValidationException::withMessages([
                'email' => 'This password reset token is invalid or has expired.',
            ]);
        }
    }
}
