import { create } from 'zustand';
import type {
  ReturnCondition,
  ReturnImage,
  ReturnReasonCode,
  ReturnRequest,
} from './types';

export interface SelectedItemDraft {
  order_item_id: number;
  product_name: string;
  unit_price: number;
  max_quantity: number;
  quantity: number;
  reason_code: ReturnReasonCode;
  condition: ReturnCondition;
}

interface ReturnDraftState {
  step: 1 | 2 | 3;
  orderNumber: string | null;
  items: Record<number, SelectedItemDraft>;
  customerNote: string;
  draftReturn: ReturnRequest | null;
  images: ReturnImage[];
  isSubmitting: boolean;

  setOrderNumber: (orderNumber: string) => void;
  setStep: (step: 1 | 2 | 3) => void;
  selectItem: (item: SelectedItemDraft) => void;
  updateItemQuantity: (orderItemId: number, quantity: number) => void;
  updateItemReason: (orderItemId: number, reason: ReturnReasonCode) => void;
  updateItemCondition: (orderItemId: number, condition: ReturnCondition) => void;
  removeItem: (orderItemId: number) => void;
  setCustomerNote: (note: string) => void;
  setDraftReturn: (draft: ReturnRequest | null) => void;
  addImage: (image: ReturnImage) => void;
  removeImage: (imageId: number) => void;
  setIsSubmitting: (loading: boolean) => void;
  reset: () => void;
}

const initialState = {
  step: 1 as const,
  orderNumber: null,
  items: {},
  customerNote: '',
  draftReturn: null,
  images: [],
  isSubmitting: false,
};

export const useReturnDraftStore = create<ReturnDraftState>((set) => ({
  ...initialState,

  setOrderNumber: (orderNumber) => set({ orderNumber }),
  setStep: (step) => set({ step }),

  selectItem: (item) =>
    set((state) => ({
      items: {
        ...state.items,
        [item.order_item_id]: item,
      },
    })),

  updateItemQuantity: (orderItemId, quantity) =>
    set((state) => {
      const existing = state.items[orderItemId];
      if (!existing) return state;
      return {
        items: {
          ...state.items,
          [orderItemId]: {
            ...existing,
            quantity: Math.max(1, Math.min(existing.max_quantity, quantity)),
          },
        },
      };
    }),

  updateItemReason: (orderItemId, reason_code) =>
    set((state) => {
      const existing = state.items[orderItemId];
      if (!existing) return state;
      return {
        items: {
          ...state.items,
          [orderItemId]: { ...existing, reason_code },
        },
      };
    }),

  updateItemCondition: (orderItemId, condition) =>
    set((state) => {
      const existing = state.items[orderItemId];
      if (!existing) return state;
      return {
        items: {
          ...state.items,
          [orderItemId]: { ...existing, condition },
        },
      };
    }),

  removeItem: (orderItemId) =>
    set((state) => {
      const nextItems = { ...state.items };
      delete nextItems[orderItemId];
      return { items: nextItems };
    }),

  setCustomerNote: (customerNote) => set({ customerNote }),
  setDraftReturn: (draftReturn) =>
    set({
      draftReturn,
      images: draftReturn?.images ?? [],
    }),

  addImage: (image) =>
    set((state) => ({
      images: [...state.images, image],
    })),

  removeImage: (imageId) =>
    set((state) => ({
      images: state.images.filter((img) => img.id !== imageId),
    })),

  setIsSubmitting: (isSubmitting) => set({ isSubmitting }),

  reset: () => set(initialState),
}));
