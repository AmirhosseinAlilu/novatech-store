import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useCurrentUser } from '@/features/auth/queries';
import { wishlistApi } from './api';
import type { ApiResponse } from '@/types/api';
import type { ProductCard } from '@/features/products/types';
import { ApiError, getErrorMessage } from '@/lib/http';
import { toastStore } from '@/stores/toastStore';

/**
 * The wishlist's query surface.
 */
export const wishlistKeys = {
  all: ['wishlist'] as const,
  list: (page = 1) => [...wishlistKeys.all, 'list', page] as const,
  ids: () => [...wishlistKeys.all, 'ids'] as const,
};

/**
 * The product ids the heart toggles against.
 */
export function useWishlistIds() {
  const { data: user } = useCurrentUser();

  return useQuery<{ product_ids: number[] }, ApiError>({
    queryKey: wishlistKeys.ids(),
    queryFn: wishlistApi.ids,
    enabled: !!user,
    staleTime: 5 * 60_000,
  });
}

/**
 * Whether a product is already saved.
 */
export function useIsWishlisted(productId: number): boolean {
  const { data: user } = useCurrentUser();

  const { data } = useQuery<{ product_ids: number[] }, ApiError, boolean>({
    queryKey: wishlistKeys.ids(),
    queryFn: wishlistApi.ids,
    enabled: !!user,
    staleTime: 5 * 60_000,
    select: (res) => res.product_ids.includes(productId),
  });

  return data ?? false;
}

/**
 * The paginated wishlist.
 */
export function useWishlist(page = 1) {
  const { data: user } = useCurrentUser();

  return useQuery<ApiResponse<ProductCard[]>, ApiError>({
    queryKey: wishlistKeys.list(page),
    queryFn: () => wishlistApi.list(page),
    enabled: !!user,
    placeholderData: (previous) => previous,
  });
}

/**
 * Toggle a product's saved state.
 */
export function useToggleWishlist() {
  const queryClient = useQueryClient();
  const { data: user } = useCurrentUser();

  return useMutation({
    mutationFn: async ({ productId, saved }: { productId: number; saved: boolean }) => {
      if (!user) {
        throw new Error('Login required');
      }
      if (saved) {
        return wishlistApi.remove(productId);
      }
      return wishlistApi.add(productId);
    },
    onMutate: async ({ productId, saved }) => {
      await queryClient.cancelQueries({ queryKey: wishlistKeys.ids() });
      const previous = queryClient.getQueryData<{ product_ids: number[] }>(wishlistKeys.ids());
      queryClient.setQueryData<{ product_ids: number[] }>(wishlistKeys.ids(), (old) => ({
        product_ids: saved
          ? (old?.product_ids ?? []).filter((id) => id !== productId)
          : Array.from(new Set([...(old?.product_ids ?? []), productId])),
      }));
      return { previous };
    },
    onError: (err, _vars, context) => {
      if (context?.previous) {
        queryClient.setQueryData(wishlistKeys.ids(), context.previous);
      }
      toastStore.getState().error(getErrorMessage(err));
    },
    onSuccess: (_data, vars) => {
      queryClient.invalidateQueries({ queryKey: wishlistKeys.all });
      toastStore.getState().success(vars.saved ? 'Removed from wishlist.' : 'Saved to wishlist.');
    },
  });
}

/**
 * Remove a saved product.
 */
export function useRemoveWishlistItem() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (productId: number) => wishlistApi.remove(productId),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: wishlistKeys.all });
    },
  });
}

/**
 * Move a wishlist product to the cart.
 */
export function useMoveToCart() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({ productId, variantId, quantity }: { productId: number; variantId?: number; quantity?: number }) =>
      wishlistApi.moveToCart(productId, variantId, quantity),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: wishlistKeys.all });
      queryClient.invalidateQueries({ queryKey: ['cart'] });
    },
  });
}
