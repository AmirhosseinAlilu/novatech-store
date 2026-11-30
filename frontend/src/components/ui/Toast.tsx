import { useEffect } from 'react';
import { CheckCircle, Info, TriangleAlert, XCircle, X } from 'lucide-react';
import { cn } from '@/lib/cn';
import { toastStore, type Toast as ToastType } from '@/stores/toastStore';
import { useUiStore } from '@/stores/uiStore';

/**
 * A toast — the transient notification the API's answers produce.
 *
 * Toasts are transient by definition, so they live in a store and render
 * here, fixed to the corner of the viewport. The accessibility contract is
 * deliberate:
 *
 *   - `role="status"` + `aria-live="polite"` for success/info — the screen
 *     reader announces it after the current utterance finishes;
 *   - `role="alert"` + `aria-live="assertive"` for error/warning — an error
 *     interrupts, because it has to be heard.
 *   - the toast is a `<div>`, never a button — it does not respond to clicks;
 *   - the close button is a real button with an `aria-label`.
 */

const icons = {
  success: CheckCircle,
  error: XCircle,
  warning: TriangleAlert,
  info: Info,
};

const variants = {
  success: 'border-success-500 bg-success-50 text-success-800',
  error: 'border-danger-500 bg-danger-50 text-danger-800',
  warning: 'border-warning-500 bg-warning-50 text-warning-800',
  info: 'border-info-500 bg-info-50 text-info-800',
};

const iconsClass = {
  success: 'text-success-600',
  error: 'text-danger-600',
  warning: 'text-warning-600',
  info: 'text-info-600',
};

function ToastItem({ toast }: { toast: ToastType }) {
  const { dismiss } = toastStore();
  const Icon = icons[toast.variant];

  useEffect(() => {
    if (toast.duration === 0) return;
    const timer = setTimeout(() => dismiss(toast.id), toast.duration ?? 5000);
    return () => clearTimeout(timer);
  }, [toast.id, toast.duration, dismiss]);

  return (
    <div
      role={toast.variant === 'error' || toast.variant === 'warning' ? 'alert' : 'status'}
      aria-live={toast.variant === 'error' || toast.variant === 'warning' ? 'assertive' : 'polite'}
      aria-atomic="true"
      className={cn(
        'flex w-full items-start gap-3 rounded-lg border-s-4 bg-white p-4 shadow-lg',
        variants[toast.variant],
        'animate-in fade-in slide-in-from-top-2',
      )}
    >
      <Icon className={cn('mt-0.5 size-5 shrink-0', iconsClass[toast.variant])} aria-hidden="true" />
      <div className="flex-1">
        <p className="font-medium">{toast.title}</p>
        {toast.description && <p className="mt-1 text-sm opacity-90">{toast.description}</p>}
      </div>
      <button
        type="button"
        onClick={() => dismiss(toast.id)}
        aria-label="Close notification"
        className="shrink-0 rounded p-1 opacity-70 transition-opacity hover:opacity-100"
      >
        <X className="size-4" aria-hidden="true" />
      </button>
    </div>
  );
}

/**
 * The toaster — the fixed region the toasts render into.
 *
 * `aria-live="polite"` on the container means the whole region is live, so a
 * toast appearing anywhere in it is announced. The toasts stack from the
 * top, newest on top, and the oldest drops off once the cap is reached.
 */
export function Toaster() {
  const toasts = toastStore((s) => s.toasts);
  const { closeMobileMenu, closeSearchOverlay } = useUiStore();

  // Toasts belong at the edge of the reading direction — bottom-end in RTL,
  // bottom-right in LTR — so they do not sit under the header.
  return (
    <div
      role="region"
      aria-label="Notifications"
      aria-live="polite"
      className="pointer-events-none fixed bottom-4 end-4 z-toast flex w-full max-w-sm flex-col gap-2 px-4 sm:px-0"
    >
      {toasts.map((toast) => (
        <div key={toast.id} className="pointer-events-auto" onClick={() => {
          // A toast in the way of the menu should not block the user's tap.
          closeMobileMenu();
          closeSearchOverlay();
        }}>
          <ToastItem toast={toast} />
        </div>
      ))}
    </div>
  );
}
