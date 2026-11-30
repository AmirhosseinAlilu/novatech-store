import { type ReactNode } from 'react';
import { Navigate, useLocation } from 'react-router';
import { useCurrentUser } from '@/features/auth/queries';
import { useAdminMe } from '@/features/admin/queries';
import { paths } from './paths';
import { Spinner } from '@/components/ui/Spinner';
import { Container } from '@/components/layout/Container';

/**
 * The route guards.
 *
 * UX only — the backend is the authority. A guard decides whether the page
 * even renders, never whether the API answers; the API answers for itself.
 *
 * All guards share the same pattern: while the identity query is still
 * resolving they show a spinner instead of a guess — a guard that flashes
 * "login page" before it knows the user is logged in is worse than one
 * that waits a moment.
 */

function GuardLoading() {
  return (
    <Container className="flex items-center justify-center py-24">
      <Spinner className="size-8 text-brand-600" />
    </Container>
  );
}

/**
 * The user must be signed in. Otherwise: login, with the intended URL
 * remembered so they come back after.
 */
export function RequireAuth({ children }: { children: ReactNode }) {
  const { data: user, isPending } = useCurrentUser();
  const location = useLocation();

  if (isPending) return <GuardLoading />;
  if (!user) {
    return <Navigate to={paths.login()} state={{ from: location.pathname + location.search }} replace />;
  }

  return <>{children}</>;
}

/**
 * The user must be signed OUT. Otherwise: wherever they were headed.
 */
export function RequireGuest({ children }: { children: ReactNode }) {
  const { data: user, isPending } = useCurrentUser();
  const location = useLocation();

  if (isPending) return <GuardLoading />;
  if (user) {
    const searchParams = new URLSearchParams(location.search);
    const queryRedirect = searchParams.get('redirect');
    const rawFrom = (location.state as { from?: string | { pathname?: string; search?: string } } | null)?.from;
    const from = typeof rawFrom === 'string' ? rawFrom : (rawFrom?.pathname ? `${rawFrom.pathname}${rawFrom.search || ''}` : null);
    const target = queryRedirect || from;
    const defaultTarget = user.role === 'admin' || user.role === 'support' ? paths.admin() : paths.home();
    return <Navigate to={target && target !== paths.login() && target !== paths.register() ? target : defaultTarget} replace />;
  }

  return <>{children}</>;
}

/**
 * The user must hold one of the roles. Otherwise: 403.
 *
 * `roles` is the allow-list — a customer asking for /admin sees Forbidden,
 * not a redirect to a page they cannot use.
 */
export function RequireRole({ roles, children }: { roles: string[]; children: ReactNode }) {
  const { data: user, isPending } = useCurrentUser();

  if (isPending) return <GuardLoading />;
  if (!user) {
    return <Navigate to={paths.login()} replace />;
  }
  if (!roles.includes(user.role)) {
    return <Navigate to="/403" replace />;
  }

  return <>{children}</>;
}

/**
 * The user must hold at least one of the named permissions. Otherwise: 403.
 *
 * The admin panel's guard — a support user asking for a page outside their
 * bundle sees Forbidden, not a broken nav or a half-rendered page. Loading
 * waits on `/admin/me`, never on a guess.
 */
export function RequirePermission({ permission, children }: { permission: string | string[]; children: ReactNode }) {
  const { data: user, isPending: userPending } = useCurrentUser();
  const { data: adminMe, isPending: mePending } = useAdminMe();
  const needed = Array.isArray(permission) ? permission : [permission];

  if (userPending || (user && mePending)) return <GuardLoading />;
  if (!user) {
    return <Navigate to={paths.login()} replace />;
  }
  if (!adminMe || !needed.some((p) => adminMe.permissions.includes(p))) {
    return <Navigate to="/403" replace />;
  }

  return <>{children}</>;
}
