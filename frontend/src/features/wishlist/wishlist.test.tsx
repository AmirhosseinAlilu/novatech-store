import { beforeEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import { QueryClient } from '@tanstack/react-query';
import { http } from '@/lib/http';
import { wishlistApi } from './api';
import { authKeys } from '@/features/auth/queries';
import { wishlistKeys } from './queries';
import WishlistPage from '@/pages/WishlistPage';
import { renderWithProviders } from '@/test/utils';

describe('Wishlist API and UI', () => {
  beforeEach(() => {
    vi.restoreAllMocks();
  });

  it('preserves paginated ApiResponse envelope in wishlistApi.list', async () => {
    const payload = {
      success: true,
      data: [
        {
          id: 75,
          name: 'Lenovo ThinkPad Laptop 9',
          slug: 'product-0075',
          short_description: null,
          primary_image: null,
          brand: null,
          category: null,
          price: {
            min_cents: 99900,
            max_cents: 99900,
            compare_at_min_cents: null,
            discount_percent: null,
            has_range: false,
          },
          rating: { average: null, count: 0 },
          in_stock: true,
          default_variant_id: 1,
        },
      ],
      meta: { current_page: 1, per_page: 24, total: 1, last_page: 1 },
      errors: [],
    };

    const spy = vi.spyOn(http, 'get').mockResolvedValueOnce({ data: payload });
    const res = await wishlistApi.list(1);

    expect(spy).toHaveBeenCalledWith('/wishlist', { params: { page: 1 } });
    expect(res.data).toHaveLength(1);
    expect(res.data?.[0]?.id).toBe(75);
    expect(res.meta.total).toBe(1);
  });

  it('renders saved products on WishlistPage when authenticated', async () => {
    const queryClient = new QueryClient({
      defaultOptions: { queries: { retry: false } },
    });

    queryClient.setQueryData(authKeys.me, {
      id: 17,
      name: 'Alex Morgan',
      email: 'customer@example.com',
      role: 'customer',
    });
    queryClient.setQueryData(wishlistKeys.ids(), { product_ids: [75] });

    vi.spyOn(http, 'get').mockImplementation((url) => {
      if (url === '/wishlist') {
        return Promise.resolve({
          data: {
            success: true,
            data: [
              {
                id: 75,
                name: 'Saved Ultrabook Pro',
                slug: 'product-0075',
                short_description: null,
                primary_image: {
                  id: 75,
                  product_id: 75,
                  variant_id: null,
                  url: '/storage/catalog/products/75/main.jpg',
                  alt_text: 'Saved Ultrabook Pro',
                  mime: 'image/jpeg',
                  width: 800,
                  height: 800,
                  size_bytes: 12000,
                  position: 0,
                  is_primary: true,
                  created_at: '',
                  updated_at: '',
                },
                brand: {
                  id: 1,
                  name: 'NovaTech',
                  slug: 'novatech',
                  description: null,
                  logo_path: null,
                  website_url: null,
                  is_active: true,
                  sort_order: 1,
                  created_at: null,
                  updated_at: null,
                },
                category: null,
                price: {
                  min_cents: 129900,
                  max_cents: 129900,
                  compare_at_min_cents: null,
                  discount_percent: null,
                  has_range: false,
                },
                rating: { average: 4.8, count: 5 },
                in_stock: true,
                default_variant_id: 75,
              },
            ],
            meta: { current_page: 1, per_page: 24, total: 1, last_page: 1 },
            errors: [],
          },
        });
      }
      if (url === '/wishlist/ids') {
        return Promise.resolve({ data: { success: true, data: { product_ids: [75] }, meta: {}, errors: [] } });
      }
      return Promise.resolve({ data: { success: true, data: null, meta: {}, errors: [] } });
    });

    renderWithProviders(<WishlistPage />, { route: '/wishlist', queryClient });

    await waitFor(() => {
      expect(screen.getByText('Saved Ultrabook Pro')).toBeInTheDocument();
    });
    expect(screen.getByRole('button', { name: /Move to cart/i })).toBeInTheDocument();
  });
});
