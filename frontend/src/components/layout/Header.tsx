import { Bell, Heart, LogOut, Menu, ShoppingCart, User } from 'lucide-react';
import { Link } from 'react-router';
import { useCurrentUser, useLogout } from '@/features/auth/queries';
import { paths } from '@/routes/paths';
import { FEATURES, NAV_ITEMS } from '@/constants';
import { env } from '@/lib/env';
import { Container } from './Container';
import { BrandLogo } from '@/components/common/BrandLogo';
import { IconButton } from '@/components/ui/IconButton';
import { SearchBox } from '@/features/search/SearchBox';
import { CategoryMenu } from '@/features/categories/components/CategoryMenu';
import { useCartCount } from '@/features/cart/queries';
import { useWishlistIds } from '@/features/wishlist/queries';
import { useUnreadCount } from '@/features/notifications/queries';
import { formatNumber } from '@/lib/formatters';
import { useState } from 'react';

/**
 * The header — the storefront's top bar.
 */
export function Header() {
  const { data: user } = useCurrentUser();
  const logoutMutation = useLogout();
  const cartCount = useCartCount();
  const { data: wishlistIds } = useWishlistIds();
  const wishlistCount = user ? (wishlistIds?.product_ids.length ?? 0) : 0;
  const { data: unreadCount } = useUnreadCount();
  const [_mobileMenuOpen, setMobileMenuOpen] = useState(false);

  return (
    <header className="sticky top-0 z-sticky border-b border-neutral-200 bg-white">
      <Container>
        <div className="flex min-h-16 flex-wrap items-center gap-x-2 gap-y-2 py-2 md:h-16 md:flex-nowrap md:gap-4 md:py-0">
          <IconButton
            icon={Menu}
            label="Menu"
            onClick={() => setMobileMenuOpen(true)}
            className="md:hidden"
            variant="ghost"
          />

          <Link to={paths.home()} className="flex items-center gap-2 text-base sm:text-xl font-bold text-brand-700 shrink-0 min-w-0">
            <BrandLogo className="size-7 sm:size-8 shrink-0" />
            <span className="truncate">{env.VITE_APP_NAME}</span>
          </Link>

          <CategoryMenu />

          <nav aria-label="Main navigation" className="hidden lg:block">
            <ul className="flex items-center gap-6">
              {NAV_ITEMS.map((item) => (
                <li key={item.href}>
                  <Link to={item.href} className="text-sm text-neutral-700 transition-colors hover:text-brand-600">
                    {item.label}
                  </Link>
                </li>
              ))}
            </ul>
          </nav>

          <div className="order-last w-full min-w-0 md:order-none md:flex-1 md:max-w-lg">
            <SearchBox />
          </div>

          <div className="ms-auto flex items-center gap-1 sm:gap-2 shrink-0 md:order-last">
            {FEATURES.wishlist && (
              <Link
                to={paths.wishlist()}
                aria-label={`Wishlist${wishlistCount > 0 ? `, ${wishlistCount} saved` : ''}`}
                className="relative hidden sm:inline-flex"
              >
                <IconButton
                  icon={Heart}
                  label="Wishlist"
                  variant="ghost"
                />
                {wishlistCount > 0 && (
                  <span
                    className="absolute -top-1 -end-1 flex size-5 items-center justify-center rounded-full bg-danger-600 text-[10px] font-bold text-white"
                    aria-hidden="true"
                  >
                    {formatNumber(Math.min(wishlistCount, 99))}
                    {wishlistCount > 99 && '+'}
                  </span>
                )}
              </Link>
            )}

            <Link to={paths.cart()} aria-label={`Shopping cart, ${cartCount} items`} className="relative">
              <IconButton
                icon={ShoppingCart}
                label="Shopping cart"
                variant="ghost"
              />
              {cartCount > 0 && (
                <span
                  className="absolute -top-1 -end-1 flex size-5 items-center justify-center rounded-full bg-danger-600 text-[10px] font-bold text-white"
                  aria-hidden="true"
                >
                  {formatNumber(Math.min(cartCount, 99))}
                  {cartCount > 99 && '+'}
                </span>
              )}
            </Link>

            {user ? (
              <>
                <Link
                  to={paths.accountNotifications()}
                  aria-label={`Notifications${unreadCount && unreadCount > 0 ? `, ${unreadCount} unread` : ''}`}
                  className="relative"
                >
                  <IconButton
                    icon={Bell}
                    label="Notifications"
                    variant="ghost"
                  />
                  {unreadCount !== null && unreadCount !== undefined && unreadCount > 0 && (
                    <span
                      className="absolute -top-1 -end-1 flex size-5 items-center justify-center rounded-full bg-danger-600 text-[10px] font-bold text-white"
                      aria-hidden="true"
                    >
                      {formatNumber(Math.min(unreadCount, 99))}
                      {unreadCount > 99 && '+'}
                    </span>
                  )}
                </Link>
                {(user.role === 'admin' || user.role === 'support') && (
                  <Link
                    to={paths.admin()}
                    className="hidden sm:flex items-center gap-1.5 rounded-lg bg-amber-50 border border-amber-200/80 px-2.5 py-1.5 text-xs font-semibold text-amber-800 hover:bg-amber-100 transition-colors"
                  >
                    <span>Admin Panel</span>
                  </Link>
                )}
                <Link
                  to={paths.account()}
                  aria-label={`Account: ${user.name}`}
                  className="flex items-center gap-2 rounded-md px-2 sm:px-3 py-2 text-sm font-medium text-neutral-700 transition-colors hover:bg-neutral-100"
                >
                  <User className="size-4" aria-hidden="true" />
                  <span className="hidden sm:inline">{user.name}</span>
                </Link>
                <IconButton
                  icon={LogOut}
                  label="Sign out"
                  variant="ghost"
                  onClick={() => logoutMutation.mutate()}
                  className="text-neutral-500 hover:text-danger-600 hover:bg-danger-50"
                />
              </>
            ) : (
              <Link
                to={paths.login()}
                className="whitespace-nowrap rounded-md bg-brand-600 px-2.5 py-1.5 sm:px-4 sm:py-2 text-xs sm:text-sm font-medium text-white transition-colors hover:bg-brand-700"
              >
                Sign In
              </Link>
            )}
          </div>
        </div>
      </Container>
    </header>
  );
}
