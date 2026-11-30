import { useEffect, useRef, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { X } from 'lucide-react';
import { cn } from '@/lib/cn';
import { IconButton } from './IconButton';

/**
 * A drawer — the side panel the storefront uses for the mobile menu and the
 * cart overlay.
 *
 * The difference from the dialog is the shape: a panel that slides in from the
 * edge of the viewport rather than a centered modal.
 *
 * `side` decides which edge it anchors to. RTL-aware by default — `end`
 * means the logical end (physical right in LTR, left in RTL), `start` the
 * opposite, so a menu that should sit at the start of the reading direction
 * comes out on the correct side for the document's direction.
 */

export interface DrawerProps {
  open: boolean;
  onClose: () => void;
  title?: string;
  children: ReactNode;
  side?: 'start' | 'end';
  className?: string;
}

const FOCUSABLE = 'a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])';

export function Drawer({ open, onClose, title, children, side = 'end', className }: DrawerProps) {
  const panelRef = useRef<HTMLDivElement>(null);
  const previousFocus = useRef<HTMLElement | null>(null);

  useEffect(() => {
    if (!open) return;

    previousFocus.current = document.activeElement as HTMLElement;

    const scrollbarWidth = window.innerWidth - document.documentElement.clientWidth;
    document.body.style.overflow = 'hidden';
    document.body.style.paddingInlineEnd = `${scrollbarWidth}px`;

    const panel = panelRef.current;
    panel?.focus();

    return () => {
      document.body.style.overflow = '';
      document.body.style.paddingInlineEnd = '';
      previousFocus.current?.focus();
    };
  }, [open]);

  useEffect(() => {
    if (!open) return;

    const panel = panelRef.current;
    if (!panel) return;

    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        onClose();
        return;
      }

      if (event.key !== 'Tab') return;

      const focusables = Array.from(panel.querySelectorAll<HTMLElement>(FOCUSABLE));
      if (focusables.length === 0) return;

      const first = focusables[0]!;
      const last = focusables[focusables.length - 1]!;

      if (event.shiftKey) {
        if (document.activeElement === first || document.activeElement === panel) {
          last.focus();
          event.preventDefault();
        }
      } else {
        if (document.activeElement === last || document.activeElement === panel) {
          first.focus();
          event.preventDefault();
        }
      }
    };

    document.addEventListener('keydown', onKeyDown);

    return () => {
      document.removeEventListener('keydown', onKeyDown);
    };
  }, [open, onClose]);

  if (!open) {
    return null;
  }

  const anchorClass = side === 'start'
    ? 'start-0 top-0 bottom-0 rounded-e-xl'
    : 'end-0 top-0 bottom-0 rounded-s-xl';

  return createPortal(
    <div className="fixed inset-0 z-modal">
      {/* Backdrop */}
      <div
        className="absolute inset-0 bg-black/50 backdrop-blur-sm"
        aria-hidden="true"
        onClick={onClose}
      />

      {/* Panel */}
      <div
        ref={panelRef}
        role="dialog"
        aria-modal="true"
        aria-labelledby={title ? 'drawer-title' : undefined}
        tabIndex={-1}
        className={cn(
          'absolute h-full w-4/5 max-w-sm bg-white shadow-xl outline-none',
          'animate-in slide-in-from-end',
          anchorClass,
          className,
        )}
      >
        <div className="flex h-full flex-col">
          <div className="flex items-center justify-between border-b border-neutral-200 px-4 py-3">
            {title && (
              <h2 id="drawer-title" className="text-lg font-semibold">
                {title}
              </h2>
            )}
            <IconButton icon={X} label="Close" onClick={onClose} size="sm" className="ms-auto" />
          </div>

          <div className="flex-1 overflow-y-auto p-4">{children}</div>
        </div>
      </div>
    </div>,
    document.body,
  );
}
