import { create } from 'zustand';
import { persist } from 'zustand/middleware';
import { z } from 'zod';

/**
 * The guest's cart — what a signed-out customer carries in localStorage.
 *
 * Identifiers and quantities only, never prices or product data. The store's
 * job is persistence and validation; prices come from /cart/quote.
 */
export interface GuestCartLine {
  variantId: number;
  quantity: number;
}

const lineSchema = z.object({
  variantId: z.number().int().min(1),
  quantity: z.number().int().min(1).max(10),
});

const storeSchema = z.object({
  lines: z.array(lineSchema).max(50),
});

export const GUEST_CART_KEY = 'shop:guest-cart:v1';
const MAX_LINES = 50;
const MAX_QUANTITY = 10;

interface GuestCartState {
  lines: GuestCartLine[];
  add: (variantId: number, quantity: number) => void;
  update: (variantId: number, quantity: number) => void;
  remove: (variantId: number) => void;
  clear: () => void;
  count: () => number;
}

export const useGuestCartStore = create<GuestCartState>()(
  persist(
    (set, get) => ({
      lines: [],

      add: (variantId, quantity) =>
        set((state) => {
          const existing = state.lines.find((l) => l.variantId === variantId);
          if (existing) {
            const next = Math.min(existing.quantity + quantity, MAX_QUANTITY);
            return {
              lines: state.lines.map((l) =>
                l.variantId === variantId ? { ...l, quantity: next } : l,
              ),
            };
          }
          if (state.lines.length >= MAX_LINES) {
            return state;
          }
          return {
            lines: [...state.lines, { variantId, quantity: Math.min(quantity, MAX_QUANTITY) }],
          };
        }),

      update: (variantId, quantity) =>
        set((state) => {
          if (quantity < 1) {
            return { lines: state.lines.filter((l) => l.variantId !== variantId) };
          }
          return {
            lines: state.lines.map((l) =>
              l.variantId === variantId ? { ...l, quantity: Math.min(quantity, MAX_QUANTITY) } : l,
            ),
          };
        }),

      remove: (variantId) =>
        set((state) => ({ lines: state.lines.filter((l) => l.variantId !== variantId) })),

      clear: () => set({ lines: [] }),

      count: () => get().lines.reduce((n, l) => n + l.quantity, 0),
    }),
    {
      name: GUEST_CART_KEY,
      partialize: (state) => ({ lines: state.lines }),
      merge: (persisted, current) => {
        if (typeof persisted !== 'object' || persisted === null) {
          return current;
        }
        const parsed = storeSchema.safeParse(persisted);
        if (!parsed.success) {
          return current;
        }
        return { ...current, lines: parsed.data.lines };
      },
    },
  ),
);
