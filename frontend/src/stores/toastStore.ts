import { create } from 'zustand';

/**
 * The toast queue — a transient UI concern, so it lives in Zustand.
 *
 * Max three visible at once; errors stay until dismissed; toasts are
 * aria-live polite for info and assertive for errors so a screen reader
 * hears them in the right order.
 */
export type ToastVariant = 'success' | 'error' | 'info' | 'warning';

export interface Toast {
  id: string;
  variant: ToastVariant;
  title: string;
  description?: string;
  duration?: number;
}

interface ToastState {
  toasts: Toast[];
  push: (toast: Omit<Toast, 'id'>) => void;
  dismiss: (id: string) => void;
  clear: () => void;

  success: (title: string, description?: string) => void;
  error: (title: string, description?: string) => void;
  info: (title: string, description?: string) => void;
  warning: (title: string, description?: string) => void;
}

let nextId = 0;

export const toastStore = create<ToastState>((set) => ({
  toasts: [],

  push: (toast) =>
    set((state) => {
      const id = `toast-${++nextId}`;
      const toasts = [...state.toasts, { ...toast, id }].slice(-3);
      return { toasts };
    }),

  dismiss: (id) =>
    set((state) => ({ toasts: state.toasts.filter((t) => t.id !== id) })),

  clear: () => set({ toasts: [] }),

  success: (title, description) =>
    toastStore.getState().push({ variant: 'success', title, description }),

  error: (title, description) =>
    toastStore.getState().push({ variant: 'error', title, description, duration: 0 }),

  info: (title, description) =>
    toastStore.getState().push({ variant: 'info', title, description }),

  warning: (title, description) =>
    toastStore.getState().push({ variant: 'warning', title, description }),
}));
