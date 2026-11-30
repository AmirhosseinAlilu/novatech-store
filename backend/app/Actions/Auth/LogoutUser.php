<?php

namespace App\Actions\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * End the current session.
 *
 * Returns void because Phase 3 has nothing to report and docs/api/overview.md
 * forbids a 204: the controller answers 200 with `data: null`.
 */
final class LogoutUser
{
    public function execute(Request $request): void
    {
        // The web SPA authenticates with a session cookie, so this is normally a
        // no-op — but if the same user ever calls logout with an API token, the
        // token that authenticated the request must die with the session.
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        Auth::guard('web')->logout();

        // Session-authenticated requests always have a session; a token request
        // does not, and must not be turned into a 500 by that.
        if ($request->hasSession()) {
            // Drops the data and issues a new id, then rotates the CSRF token,
            // so the SPA must re-fetch /sanctum/csrf-cookie before its next
            // state-changing call. Documented in docs/api/overview.md.
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }
}
