import { Container } from '@/components/layout/Container';
import { Seo } from '@/components/common/Seo';
import { SearchX } from 'lucide-react';
import { LinkButton } from '@/components/ui/Button';
import { paths } from '@/routes/paths';

/**
 * The 404 — a slug that matched nothing, or a route that does not exist.
 */
export function NotFoundPage() {
  return (
    <Container size="sm" className="py-24">
      <Seo title="Page Not Found" />
      <div className="flex flex-col items-center gap-6 text-center">
        <div className="text-neutral-300">
          <SearchX className="size-20" aria-hidden="true" />
        </div>
        <div>
          <h1 className="text-2xl font-bold text-neutral-800">Page Not Found</h1>
          <p className="mt-2 text-neutral-600">The page you are looking for does not exist or has been moved.</p>
        </div>
        <LinkButton to={paths.home()}>Back to Home</LinkButton>
      </div>
    </Container>
  );
}
