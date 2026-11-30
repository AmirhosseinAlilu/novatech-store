import { Outlet } from 'react-router';

/**
 * The invoice page's shell — deliberately chromeless.
 *
 * A printable document must not carry the storefront's header, footer or
 * bottom nav into the printed page. This layout exists so `/orders/:n/invoice`
 * renders inside the app's layout tree without inheriting RootLayout's
 * chrome, which would both look wrong on screen and print wrong on paper.
 */
export function InvoiceLayout() {
  return <Outlet />;
}
