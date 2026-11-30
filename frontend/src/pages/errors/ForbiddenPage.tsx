import { Container } from '@/components/layout/Container';
import { Seo } from '@/components/common/Seo';
import { ShieldX } from 'lucide-react';
import { LinkButton } from '@/components/ui/Button';
import { paths } from '@/routes/paths';

/**
 * The 403 — the user is signed in but not for this.
 */
export function ForbiddenPage() {
  return (
    <Container size="sm" className="py-24">
      <Seo title="Access Denied" />
      <div className="flex flex-col items-center gap-6 text-center">
        <div className="text-neutral-300">
          <ShieldX className="size-20" aria-hidden="true" />
        </div>
        <div>
          <h1 className="text-2xl font-bold text-neutral-800">Access Denied</h1>
          <p className="mt-2 text-neutral-600">You do not have permission to access this page.</p>
        </div>
        <LinkButton to={paths.home()}>Back to Home</LinkButton>
      </div>
    </Container>
  );
}
