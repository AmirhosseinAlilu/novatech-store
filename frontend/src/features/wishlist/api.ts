import { http } from '@/lib/http';
import type { ProductCard } from '@/features/products/types';
import type { ApiResponse } from '@/types/api';

/**
 * The wishlist API surface.
 */
export const wishlistApi = {
  /**
   * The caller's saved products, paginated.
   */
  list: (page = 1) =>
    http
      .get<{ data: ApiResponse<ProductCard[]> }>('/wishlist', { params: { page } })
      .then((res) => res.data.data),

  /**
   * The product ids only — the heart's state.
   */
  ids: () =>
    http.get<{ data: { product_ids: number[] } }>('/wishlist/ids').then((res) => res.data.data),

  /**
   * Save a product.
   */
  add: (productId: number) =>
    http.post<{ data: { product_ids: number[] } }>('/wishlist/items', { product_id: productId }).then((res) => res.data.data),

  /**
   * Forget a saved product.
   */
  remove: (productId: number) => http.delete(`/wishlist/items/${productId}`).then(() => undefined),

  /**
   * Move a saved product to the cart.
   */
  moveToCart: (productId: number, variantId?: number, quantity?: number) =>
    http
      .post(`/wishlist/items/${productId}/move-to-cart`, {
        variant_id: variantId,
        quantity: quantity ?? 1,
      })
      .then(() => undefined),
};
