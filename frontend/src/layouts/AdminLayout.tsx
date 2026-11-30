import { useState } from 'react';
import { Outlet, Link, useLocation, Navigate } from 'react-router';
import { cn } from '@/lib/cn';
import { paths } from '@/routes/paths';
import { useAdminMe } from '@/features/admin/queries';
import { useCurrentUser, useLogout } from '@/features/auth/queries';
import { Spinner } from '@/components/ui/Spinner';
import { Container } from '@/components/layout/Container';
import { LogOut } from 'lucide-react';

/**
 * The admin shell — sidebar nav filtered by what the actor may see, a
 * topbar with a back-to-store link and the user menu, and the page outlet.
 *
 * `/admin/me` is the source of truth for which nav items exist: the backend
 * reports the actor's permissions and the nav is just a filtered lookup —
 * nothing is hidden by client logic alone.
 */

interface NavItem {
  href: string;
  label: string;
  /** Any one of these unlocks the item — a staff member holding none sees nothing. */
  permissions: string[];
}

const navItems: NavItem[] = [
  { href: paths.admin(), label: 'Dashboard', permissions: ['dashboard.view'] },
  { href: paths.adminProducts(), label: 'Products', permissions: ['products.view'] },
  { href: paths.adminOrders(), label: 'Orders', permissions: ['orders.view'] },
  { href: paths.adminReturns(), label: 'Returns (RMA)', permissions: ['returns.view', 'returns.process'] },
  { href: paths.adminRefunds(), label: 'Refund Transactions', permissions: ['refunds.view', 'returns.refund'] },
  { href: paths.adminUsers(), label: 'Users', permissions: ['users.view'] },
  { href: paths.adminBlogPosts(), label: 'Blog Posts', permissions: ['blog.manage'] },
  { href: paths.adminBlogCategories(), label: 'Blog Categories', permissions: ['blog.manage'] },
  { href: paths.adminComments(), label: 'Comment Moderation', permissions: ['comments.moderate'] },
  { href: paths.adminSeoRedirects(), label: 'SEO Redirects', permissions: ['seo.manage'] },
  { href: paths.adminDrafts(), label: 'AI Drafts', permissions: ['drafts.review'] },
  { href: paths.adminIntegrations(), label: 'Webhooks & API', permissions: ['integrations.manage'] },
  { href: paths.adminMessaging(), label: 'SMS & Messaging', permissions: ['messaging.view'] },
  { href: paths.adminSearch(), label: 'Search Management', permissions: ['search.view', 'search.manage'] },
];

export function AdminLayout() {
  const { data: user, isPending: userPending } = useCurrentUser();
  const { data: adminMe, isPending: mePending } = useAdminMe();
  const logoutMutation = useLogout();
  const location = useLocation();
  const [collapsed, setCollapsed] = useState(false);

  if (userPending || (user && mePending)) {
    return (
      <Container className="flex min-h-screen items-center justify-center">
        <Spinner className="size-8 text-brand-600" />
      </Container>
    );
  }

  if (!user) {
    return <Navigate to={paths.login()} replace />;
  }

  // A user with no admin permissions at all (a customer who guessed the URL)
  // gets Forbidden — the shell itself never renders an empty nav.
  if (!adminMe) {
    return <Navigate to="/403" replace />;
  }

  const visible = navItems.filter((item) =>
    item.permissions.some((p) => adminMe.permissions.includes(p)),
  );

  return (
    <div className="flex min-h-screen flex-col bg-neutral-50 md:flex-row">
      {/* Skip link — keyboard users jump straight to the content. */}
      <a
        href="#admin-main"
        className="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:rounded-md focus:bg-brand-600 focus:px-4 focus:py-2 focus:text-white"
      >
        Skip to content
      </a>

      <aside
        aria-label="Admin sidebar"
        className={cn(
          'shrink-0 border-b border-neutral-200 bg-white transition-all md:border-b-0 md:border-e',
          collapsed ? 'md:w-16' : 'md:w-56',
        )}
      >
        <div className="flex items-center justify-between gap-2 border-b border-neutral-100 p-4">
          <Link
            to={paths.admin()}
            className={cn('text-sm font-bold text-brand-700', collapsed && 'sr-only md:hidden')}
          >
            Admin Panel
          </Link>
          <button
            type="button"
            onClick={() => setCollapsed((c) => !c)}
            aria-label={collapsed ? 'Expand menu' : 'Collapse menu'}
            aria-expanded={!collapsed}
            className="hidden rounded-md p-1.5 text-neutral-500 transition-colors hover:bg-neutral-100 hover:text-neutral-700 md:block"
          >
            <svg className={cn('size-4 transition-transform', collapsed && 'rotate-180')} viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
              <path d="M10 12L6 8l4-4" strokeLinecap="round" strokeLinejoin="round" />
            </svg>
          </button>
        </div>

        <nav aria-label="Admin sections" className="p-3">
          <ul className="flex flex-col gap-0.5">
            {visible.map((item) => {
              const active = location.pathname === item.href;
              return (
                <li key={item.href}>
                  <Link
                    to={item.href}
                    aria-current={active ? 'page' : undefined}
                    title={collapsed ? item.label : undefined}
                    className={cn(
                      'flex items-center gap-3 rounded-md px-3 py-2 text-sm transition-colors',
                      active
                        ? 'bg-brand-50 font-medium text-brand-700'
                        : 'text-neutral-700 hover:bg-neutral-100',
                    )}
                  >
                    <span className={cn(collapsed && 'md:sr-only')}>{item.label}</span>
                  </Link>
                </li>
              );
            })}
          </ul>
        </nav>
      </aside>

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="flex items-center justify-between gap-4 border-b border-neutral-200 bg-white px-4 py-3 md:px-6">
          <Link
            to={paths.home()}
            className="rounded-md px-3 py-1.5 text-sm text-neutral-600 transition-colors hover:bg-neutral-100 hover:text-neutral-900"
          >
            ← Back to Store
          </Link>
          <div className="flex items-center gap-3 text-sm">
            <span className="text-neutral-500">{adminMe.user.name}</span>
            <span className="rounded-full bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-700">
              {adminMe.roles[0] ?? 'Staff'}
            </span>
            <button
              type="button"
              onClick={() => logoutMutation.mutate()}
              disabled={logoutMutation.isPending}
              aria-label="Sign out"
              className="flex items-center gap-1.5 rounded-md px-2 py-1 text-xs text-rose-600 hover:bg-rose-50 transition-colors"
            >
              <LogOut className="size-3.5" aria-hidden="true" />
              <span>Sign out</span>
            </button>
          </div>
        </header>

        <main id="admin-main" className="flex-1 overflow-y-auto p-4 md:p-6">
          <Outlet />
        </main>
      </div>
    </div>
  );
}
