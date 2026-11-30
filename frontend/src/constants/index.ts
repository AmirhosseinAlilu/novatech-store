/**
 * Static store branding, currency unit label, and navigation items.
 */

export const APP_NAME = 'NovaTech Store';

export const CURRENCY_LABEL = 'USD';

export const FEATURES = {
  cart: true,
  wishlist: true,
  compare: true,
} as const;

export const BUY_NOW_TARGET = 'cart' as const;

export const NAV_ITEMS = [
  { href: '/', label: 'Home' },
  { href: '/products', label: 'Products' },
  { href: '/blog', label: 'Blog' },
] as const;

export const ADMIN_NAV_ITEMS = [
  { href: '/admin', label: 'Dashboard' },
  { href: '/admin/products', label: 'Products' },
  { href: '/admin/orders', label: 'Orders' },
  { href: '/admin/users', label: 'Users' },
] as const;
