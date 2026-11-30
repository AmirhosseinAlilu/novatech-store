import { Home, Search, ShoppingCart, User } from 'lucide-react';
import { Link, useLocation } from 'react-router';
import { cn } from '@/lib/cn';
import { paths } from '@/routes/paths';
import { useCurrentUser } from '@/features/auth/queries';

/**
 * The mobile bottom bar — thumb-reach navigation on small screens.
 *
 * The four destinations a mobile user always has one thumb away: home,
 * products, cart, account. A `NavLink` so the active tab is marked with
 * `aria-current="page"`; the label is a real text label, not an icon-only
 * button, so a screen reader does not have to guess.
 */
const items = [
  { href: paths.home(), label: 'Home', icon: Home },
  { href: paths.products(), label: 'Shop', icon: Search },
  { href: paths.cart(), label: 'Cart', icon: ShoppingCart },
  { href: paths.account(), label: 'Account', icon: User },
] as const;

export function MobileBottomNav() {
  const location = useLocation();
  const { data: user } = useCurrentUser();

  return (
    <nav
      aria-label="Bottom navigation"
      className="fixed bottom-0 start-0 end-0 z-sticky border-t border-neutral-200 bg-white md:hidden"
    >
      <ul className="flex h-14 items-stretch">
        {items.map((item) => {
          const active = location.pathname === item.href;
          const Icon = item.icon;
          const isAccount = item.href === paths.account();
          const href = isAccount && !user ? paths.login() : item.href;

          return (
            <li key={item.href} className="flex-1">
              <Link
                to={href}
                aria-current={active ? 'page' : undefined}
                className={cn(
                  'flex h-full flex-col items-center justify-center gap-0.5 text-xs transition-colors',
                  active ? 'text-brand-600' : 'text-neutral-500 hover:text-neutral-700',
                )}
              >
                <Icon className="size-5" aria-hidden="true" />
                <span>{item.label}</span>
              </Link>
            </li>
          );
        })}
      </ul>
    </nav>
  );
}
