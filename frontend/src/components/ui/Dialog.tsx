import { useEffect, useRef, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { X } from 'lucide-react';
import { cn } from '@/lib/cn';
import { IconButton } from './IconButton';

/**
 * A dialog — the modal the storefront uses for confirmations and overlays.
 *
 * The component manages what the browser cannot:
 *
 *   - focus trap: Tab/Shift+Tab stay inside while the dialog is open
 *   - scroll lock: the body does not scroll behind the modal
 *   - focus return: closing puts the user back where they came from
 *   - backdrop click: a click on the backdrop closes the dialog
 *   - Escape closes the dialog
 *
 * The panel is centered and scrollable when the content is taller than the
 * viewport, so a long form does not push the buttons off-screen.
 */

export interface DialogProps {
  open: boolean;
  onClose: () => void;
  title?: string;
  description?: string;
  children: ReactNode;
  className?: string;
  showClose?: boolean;
}

const FOCUSABLE = 'a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])';

export function Dialog({ open, onClose, title, description, children, className, showClose = true }: DialogProps) {
  const dialogRef = useRef<HTMLDivElement>(null);
  const previousFocus = useRef<HTMLElement | null>(null);

  useEffect(() => {
    if (!open) return;

    previousFocus.current = document.activeElement as HTMLElement;

    const scrollbarWidth = window.innerWidth - document.documentElement.clientWidth;
    document.body.style.overflow = 'hidden';
    document.body.style.paddingInlineEnd = `${scrollbarWidth}px`;

    const dialog = dialogRef.current;
    dialog?.focus();

    return () => {
      document.body.style.overflow = '';
      document.body.style.paddingInlineEnd = '';
      previousFocus.current?.focus();
    };
  }, [open]);

  useEffect(() => {
    if (!open) return;

    const dialog = dialogRef.current;
    if (!dialog) return;

    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        onClose();
        return;
      }

      if (event.key !== 'Tab') return;

      const focusables = Array.from(dialog.querySelectorAll<HTMLElement>(FOCUSABLE));
      if (focusables.length === 0) return;

      const first = focusables[0]!;
      const last = focusables[focusables.length - 1]!;

      if (event.shiftKey) {
        if (document.activeElement === first || document.activeElement === dialog) {
          last.focus();
          event.preventDefault();
        }
      } else {
        if (document.activeElement === last || document.activeElement === dialog) {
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

  return createPortal(
    <div className="fixed inset-0 z-modal flex items-center justify-center p-4">
      {/* Backdrop — the scrim behind the dialog */}
      <div
        className="absolute inset-0 bg-black/50 backdrop-blur-sm"
        aria-hidden="true"
        onClick={onClose}
      />

      {/* Panel — the dialog itself */}
      <div
        ref={dialogRef}
        role="dialog"
        aria-modal="true"
        aria-labelledby={title ? 'dialog-title' : undefined}
        aria-describedby={description ? 'dialog-description' : undefined}
        tabIndex={-1}
        className={cn(
          'relative z-10 w-full max-w-lg rounded-xl bg-white p-6 shadow-xl outline-none',
          'animate-in fade-in-0 zoom-in-95',
          className,
        )}
      >
        {(title || showClose) && (
          <div className="mb-4 flex items-start justify-between gap-4">
            {title && (
              <h2 id="dialog-title" className="text-xl font-semibold">
                {title}
              </h2>
            )}
            {showClose && (
              <IconButton
                icon={X}
                label="Close"
                onClick={onClose}
                className="ms-auto"
                size="sm"
              />
            )}
          </div>
        )}

        {description && (
          <p id="dialog-description" className="mb-4 text-sm text-neutral-600">
            {description}
          </p>
        )}

        <div className="min-h-0">{children}</div>
      </div>
    </div>,
    document.body,
  );
}
