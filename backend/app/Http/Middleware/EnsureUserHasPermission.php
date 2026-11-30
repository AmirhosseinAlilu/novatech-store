<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use LogicException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Server-side permission gate — `permission:reviews.moderate` on a route.
 *
 * The granular counterpart to `role:` — a role is the broad "what kind of
 * user", a permission is the specific "what may they do". Admin passes
 * every check; a staff member passes only the permissions they were
 * seeded with.
 *
 * Always pair it with `auth:sanctum` — this middleware answers 401 for a
 * guest on its own, but the route should say what it requires.
 */
final class EnsureUserHasPermission
{
    /**
     * @param  Closure(Request): Response  $next
     *
     * @throws AuthenticationException when the request carries no user
     * @throws AccessDeniedHttpException when the user lacks the permission
     */
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        if ($permissions === []) {
            throw new LogicException('The [permission] middleware needs at least one permission name.');
        }

        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        // Each argument is a comma-separated permission set — the caller
        // needs ANY ONE of them, not all. `permission:a,b` means "a or b".
        $granted = false;
        foreach ($permissions as $permission) {
            if ($user->hasPermission($permission)) {
                $granted = true;
                break;
            }
        }

        if (! $granted) {
            throw new AccessDeniedHttpException('You are not allowed to perform this action.');
        }

        return $next($request);
    }
}
