import { Link } from 'react-router';
import { Container } from './Container';
import { BrandLogo } from '@/components/common/BrandLogo';
import { env } from '@/lib/env';
import { paths } from '@/routes/paths';

/**
 * Storefront footer.
 */
export function Footer() {
  return (
    <footer className="mt-auto border-t border-neutral-200 bg-white py-8">
      <Container>
        <div className="flex flex-col items-center justify-between gap-4 md:flex-row">
          <div className="flex items-center gap-2.5 text-sm text-neutral-500">
            <BrandLogo className="size-6" />
            <p>
              © {new Date().getFullYear()} {env.VITE_APP_NAME} — NovaTech Commerce Inc.
            </p>
          </div>

          <nav aria-label="Footer links">
            <ul className="flex items-center gap-6 text-sm text-neutral-500">
              <li>
                <Link to={paths.home()} className="transition-colors hover:text-brand-600">
                  Home
                </Link>
              </li>
              <li>
                <Link to={paths.products()} className="transition-colors hover:text-brand-600">
                  Products
                </Link>
              </li>
              <li>
                <Link to={paths.blog()} className="transition-colors hover:text-brand-600">
                  Blog
                </Link>
              </li>
            </ul>
          </nav>
        </div>
      </Container>
    </footer>
  );
}
