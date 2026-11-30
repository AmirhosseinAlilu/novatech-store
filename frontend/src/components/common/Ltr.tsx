import { type ReactNode } from 'react';
import { cn } from '@/lib/cn';

/**
 * Left-to-right isolation.
 *
 * Mixed directional text and technical strings do not always share a reading
 * direction, and a mixed line can break when the browser has to guess. Wrap
 * any LTR content — a SKU, an email, a URL, a code snippet — in this so the
 * bidi algorithm treats it as one block and does not shuffle the punctuation
 * around it.
 */

export function Ltr({ children, className }: { children: ReactNode; className?: string }) {
  return (
    <span dir="ltr" className={cn('unicode-bidi-isolate', className)}>
      {children}
    </span>
  );
}
