import { lazy, Suspense } from 'react';
import { Spinner } from '@/components/ui/Spinner';
import { Container } from '@/components/layout/Container';

/**
 * The dev gallery's lazy wrapper.
 *
 * The route table imports this rather than the page itself, so the gallery's
 * code is a separate chunk that never reaches the production bundle —
 * `import.meta.env.DEV` is false in `vite build`, and the branch below is
 * dead-code-eliminated.
 */
export function DevGallery() {
  if (!import.meta.env.DEV) {
    return null;
  }

  const ComponentsGalleryPage = lazy(() => import('./ComponentsGalleryPage'));

  return (
    <Suspense
      fallback={
        <Container className="flex items-center justify-center py-24">
          <Spinner className="size-8 text-brand-600" />
        </Container>
      }
    >
      <ComponentsGalleryPage />
    </Suspense>
  );
}
