import { Outlet } from 'react-router';
import { Header } from '@/components/layout/Header';
import { Footer } from '@/components/layout/Footer';
import { MobileBottomNav } from '@/components/layout/MobileBottomNav';
import { CompareTray } from '@/features/compare/components/CompareTray';

/**
 * The storefront's shell — header, main, footer, mobile bottom nav, compare tray.
 *
 * `<Outlet/>` is where the page lives; everything around it is what every
 * page shares. The skip link lands on `#main` so a keyboard user jumps
 * straight to the content.
 */
export function RootLayout() {
  return (
    <div className="flex min-h-screen flex-col">
      <a href="#main" className="skip-to-content">
        Skip to main content
      </a>
      <Header />
      <main id="main" className="flex-1 pb-16 md:pb-0">
        <Outlet />
      </main>
      <Footer />
      <MobileBottomNav />
      <CompareTray />
    </div>
  );
}
