import { Container } from '@/components/layout/Container';
import { Seo } from '@/components/common/Seo';
import { PackageOpen } from 'lucide-react';
import { Button } from '@/components/ui/Button';
import { useNavigate } from 'react-router';

/**
 * The honest placeholder — a page that is not built yet.
 *
 * Named for the phase that delivers it, not "under construction" — a
 * customer should know the feature exists and when to expect it, not wonder
 * if the app is broken.
 */
export function ComingSoonPage({
  title,
  phase,
  description,
}: {
  title: string;
  phase: string;
  description?: string;
}) {
  const navigate = useNavigate();

  return (
    <Container size="sm" className="py-24">
      <Seo title={title} />
      <div className="flex flex-col items-center gap-6 text-center">
        <div className="text-neutral-300">
          <PackageOpen className="size-20" aria-hidden="true" />
        </div>
        <div>
          <h1 className="text-2xl font-bold text-neutral-800">{title}</h1>
          {description && <p className="mt-2 text-neutral-600">{description}</p>}
          <p className="mt-4 text-sm font-medium text-brand-600">Coming in Phase {phase}</p>
        </div>
        <Button variant="secondary" onClick={() => navigate(-1)}>
          Go Back
        </Button>
      </div>
    </Container>
  );
}
