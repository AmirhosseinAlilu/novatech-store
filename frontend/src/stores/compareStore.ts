import { create } from 'zustand';
import { persist } from 'zustand/middleware';
import { z } from 'zod';

/**
 * The compare list — the products a customer is weighing against each other.
 *
 * Ids only, persisted: the matrix comes from the `/compare` endpoint, so the
 * store holds just what the user picked rather than the products' data.
 * The two invariants it enforces:
 *
 *   - max 4 items — the table has a column limit;
 *   - all items share one primary category — a laptop and a shoe cannot
 *     meaningfully sit in the same table.
 *
 * Adding a product from another category replaces the whole list after a
 * confirmation rather than dropping the new one silently.
 */
const MAX_ITEMS = 4;

const itemSchema = z.object({
  productId: z.number().int().min(1),
  categoryId: z.number().int().min(1).nullable(),
});

const previewSchema = z.object({
  name: z.string(),
  imageUrl: z.string().nullable(),
});

const storeSchema = z.object({
  items: z.array(itemSchema).max(MAX_ITEMS),
  previews: z.record(z.string(), previewSchema).optional(),
});

export const COMPARE_KEY = 'shop:compare:v1';

interface CompareItem {
  productId: number;
  categoryId: number | null;
}

export interface ComparePreview {
  name: string;
  imageUrl: string | null;
}

interface CompareState {
  items: CompareItem[];
  categoryId: number | null;
  previews: Record<number, ComparePreview>;

  add: (item: CompareItem) => boolean;
  addOrReplace: (item: CompareItem, replace: boolean) => { ok: boolean; needsConfirm: boolean };
  setPreview: (productId: number, preview: ComparePreview) => void;
  remove: (productId: number) => void;
  clear: () => void;
  count: () => number;
  isFull: () => boolean;
  has: (productId: number) => boolean;
}

export const useCompareStore = create<CompareState>()(
  persist(
    (set, get) => ({
      items: [],
      categoryId: null,
      previews: {},

      add: (item) => {
        const state = get();
        if (state.items.some((i) => i.productId === item.productId)) {
          return false;
        }
        if (state.items.length >= MAX_ITEMS) {
          return false;
        }
        if (state.categoryId === null) {
          set({ items: [...state.items, item], categoryId: item.categoryId });
          return true;
        }
        if (item.categoryId === state.categoryId) {
          set({ items: [...state.items, item] });
          return true;
        }
        return false;
      },

      addOrReplace: (item, replace) => {
        const state = get();
        if (state.items.some((i) => i.productId === item.productId)) {
          return { ok: false, needsConfirm: false };
        }
        if (state.items.length >= MAX_ITEMS) {
          return { ok: false, needsConfirm: false };
        }
        if (state.categoryId === null || item.categoryId === state.categoryId) {
          set({
            items: [...state.items, item],
            categoryId: item.categoryId ?? state.categoryId,
          });
          return { ok: true, needsConfirm: false };
        }
        if (replace) {
          set({ items: [item], categoryId: item.categoryId });
          return { ok: true, needsConfirm: false };
        }
        return { ok: false, needsConfirm: true };
      },

      setPreview: (productId, preview) =>
        set((state) => ({
          previews: { ...state.previews, [productId]: preview },
        })),

      remove: (productId) =>
        set((state) => {
          const next = state.items.filter((i) => i.productId !== productId);
          const { [productId]: _removed, ...restPreviews } = state.previews;
          return {
            items: next,
            categoryId: next.length === 0 ? null : state.categoryId,
            previews: next.length === 0 ? {} : restPreviews,
          };
        }),

      clear: () => set({ items: [], categoryId: null, previews: {} }),

      count: () => get().items.length,

      isFull: () => get().items.length >= MAX_ITEMS,

      has: (productId) => get().items.some((i) => i.productId === productId),
    }),
    {
      name: COMPARE_KEY,
      merge: (persisted, current) => {
        if (typeof persisted !== 'object' || persisted === null) {
          return current;
        }
        const parsed = storeSchema.safeParse(persisted);
        if (!parsed.success) {
          return current;
        }
        const rawPreviews = parsed.data.previews ?? {};
        const previews: Record<number, ComparePreview> = {};
        for (const [key, val] of Object.entries(rawPreviews)) {
          const id = Number(key);
          if (Number.isInteger(id) && id > 0) {
            previews[id] = val;
          }
        }
        const items = parsed.data.items.slice(0, MAX_ITEMS);
        return {
          ...current,
          items,
          categoryId: items[0]?.categoryId ?? null,
          previews,
        };
      },
    },
  ),
);

// Cross-tab sync — a compare list that changes in one tab changes in all.
if (typeof window !== 'undefined') {
  window.addEventListener('storage', (event) => {
    if (event.key === COMPARE_KEY) {
      useCompareStore.persist.rehydrate();
    }
  });
}
