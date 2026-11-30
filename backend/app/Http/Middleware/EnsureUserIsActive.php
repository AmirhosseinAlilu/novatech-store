<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * The deactivated-account gate.
 *
 * Deactivation revokes a user's Sanctum tokens at write time, but a stateful
 * session cookie survives until it expires — this middleware is what stops
 * that session mid-flight. Sits between `auth:sanctum` (is there a user?)
 * and `permission:` (may they do this?).
 */
final class EnsureUserIsActive
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        if (! $user->is_active) {
            throw new AccessDeniedHttpException('This account is deactivated.');
        }

        return $next($request);
    }
}
