<?php

namespace App\Actions\Auth;

use Illuminate\Support\Facades\Password;

/**
 * Send a password reset link.
 *
 * Returns nothing, and throws nothing for an unknown address, on purpose. The
 * broker distinguishes three outcomes:
 *
 *   RESET_LINK_SENT   — the address exists and a link is on its way
 *   INVALID_USER      — no such address
 *   RESET_THROTTLED   — the address exists and asked again within 60 seconds
 *
 * Surfacing them would turn this endpoint into an account-existence oracle: a
 * caller could test any address just by watching which answer came back. So the
 * result is discarded and the controller always answers identically. The real
 * signal lives in the mail the account owner receives.
 *
 * Known limitation: MAIL_MAILER=log locally, so nothing is delivered until a
 * real mailer is configured. See docs/architecture/backend.md.
 */
final class SendPasswordResetLink
{
    public function execute(string $email): void
    {
        Password::broker()->sendResetLink(['email' => $email]);
    }
}
