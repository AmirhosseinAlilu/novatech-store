<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use LogicException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Server-side role gate. Register the alias in bootstrap/app.php and opt a route
 * in with `role:admin` or `role:admin,support`.
 *
 * This is the only place a role decides access. React route guards are UX: the
 * API is the security boundary (docs/architecture/security.md).
 *
 * Always pair it with `auth:sanctum` — this middleware answers 401 for a guest
 * on its own, but the route should say what it requires.
 */
final class EnsureUserHasRole
{
    /**
     * @param  Closure(Request): Response  $next
     *
     * @throws AuthenticationException when the request carries no user
     * @throws AccessDeniedHttpException when the user holds none of the roles
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $expected = $this->resolveRoles($roles);

        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        if (! $user->hasRole(...$expected)) {
            throw new AccessDeniedHttpException('You are not allowed to perform this action.');
        }

        return $next($request);
    }

    /**
     * Turn the route parameters into enum cases, failing loudly on a typo.
     *
     * A misspelled `role:adminn` would otherwise deny every user forever with
     * no signal, so an unknown role is a programming error, not a 403.
     *
     * @param  list<string>  $roles
     * @return list<UserRole>
     */
    private function resolveRoles(array $roles): array
    {
        if ($roles === []) {
            throw new LogicException('The [role] middleware needs at least one role, e.g. "role:admin".');
        }

        return array_map(static function (string $role): UserRole {
            return UserRole::tryFrom($role)
                ?? throw new LogicException(sprintf('The [role] middleware received the unknown role "%s".', $role));
        }, $roles);
    }
}
