import { Outlet } from 'react-router';
import { Container } from '@/components/layout/Container';
import { cn } from '@/lib/cn';
import { paths } from '@/routes/paths';
import { Link, useLocation } from 'react-router';

/**
 * The account section's shell — the sidebar nav and the page outlet.
 *
 * The account area is a different beast from the storefront: narrower,
 * self-contained, and centred on the user's own data rather than the
 * catalogue.
 */
const navItems = [
  { href: paths.account(), label: 'Account Overview' },
  { href: paths.accountOrders(), label: 'Orders' },
  { href: paths.wishlist(), label: 'Wishlist' },
  { href: paths.accountReturns(), label: 'Returns' },
  { href: paths.accountReviews(), label: 'Reviews' },
  { href: paths.accountQuestions(), label: 'Questions' },
  { href: paths.accountAddresses(), label: 'Addresses' },
  { href: paths.accountNotifications(), label: 'Notifications' },
  { href: paths.accountPreferences(), label: 'Messaging Preferences' },
  { href: paths.accountSecurity(), label: 'Security & Sign-in' },
  { href: paths.accountProfile(), label: 'Account Details' },
];

export function AccountLayout() {
  const location = useLocation();

  return (
    <Container size="lg" className="py-8">
      <div className="flex flex-col gap-8 md:flex-row">
        <aside className="w-full shrink-0 md:w-56">
          <nav aria-label="Account menu">
            <ul className="flex flex-col gap-1 rounded-lg border border-neutral-200 bg-white p-2">
              {navItems.map((item) => {
                const active = location.pathname === item.href;
                return (
                  <li key={item.href}>
                    <Link
                      to={item.href}
                      aria-current={active ? 'page' : undefined}
                      className={cn(
                        'block rounded-md px-3 py-2 text-sm transition-colors',
                        active
                          ? 'bg-brand-50 font-medium text-brand-700'
                          : 'text-neutral-700 hover:bg-neutral-50',
                      )}
                    >
                      {item.label}
                    </Link>
                  </li>
                );
              })}
            </ul>
          </nav>
        </aside>

        <div className="min-w-0 flex-1">
          <Outlet />
        </div>
      </div>
    </Container>
  );
}
