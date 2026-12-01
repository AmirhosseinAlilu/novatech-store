import { beforeEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import { QueryClient } from '@tanstack/react-query';
import { http } from '@/lib/http';
import { compareApi } from './api';
import { CompareTray } from './components/CompareTray';
import ComparePage from '@/pages/ComparePage';
import { useCompareStore } from '@/stores/compareStore';
import { renderWithProviders } from '@/test/utils';

describe('Compare API and UI', () => {
  beforeEach(() => {
    useCompareStore.getState().clear();
    vi.restoreAllMocks();
  });

  it('preserves ApiResponse data and meta envelope in compareApi.compare', async () => {
    const payload = {
      success: true,
      data: {
        products: [
          {
            id: 1,
            name: 'Lenovo ThinkPad Laptop 1',
            slug: 'product-0001',
            image: { url: '/storage/catalog/products/1/main.jpg', alt: 'ThinkPad' },
            brand: 'PixelTech',
            min_price_cents: 89899,
            rating_avg: null,
            rating_count: 0,
          },
          {
            id: 2,
            name: 'MacBook Pro 14',
            slug: 'product-0002',
            image: { url: '/storage/catalog/products/2/main.jpg', alt: 'MacBook' },
            brand: 'Apple',
            min_price_cents: 159900,
            rating_avg: 48,
            rating_count: 12,
          },
        ],
        rows: [
          {
            key: 'price',
            label: 'Price',
            group: 'Price',
            values: { '1': 89899, '2': 159900 },
            is_different: true,
          },
        ],
      },
      meta: { missing_ids: [] },
      errors: [],
    };

    const spy = vi.spyOn(http, 'get').mockResolvedValueOnce({ data: payload });
    const res = await compareApi.compare([1, 2]);

    expect(spy).toHaveBeenCalledWith('/compare', { params: { ids: '1,2' } });
    expect(res.data?.products).toHaveLength(2);
    expect(res.meta).toEqual({ missing_ids: [] });
  });

  it('renders single-item preview image in CompareTray and hides tray on /compare', () => {
    const store = useCompareStore.getState();
    store.add({ productId: 10, categoryId: 1 });
    store.setPreview(10, {
      name: 'Samsung Galaxy S24 Ultra',
      imageUrl: '/storage/catalog/products/10/main.jpg',
    });

    const { unmount } = renderWithProviders(<CompareTray />, { route: '/products' });
    const img = screen.getByAltText('Samsung Galaxy S24 Ultra');
    expect(img).toHaveAttribute('src', '/storage/catalog/products/10/main.jpg');
    expect(screen.getByText(/Compare \(1\)/i)).toBeInTheDocument();
    unmount();

    const { container } = renderWithProviders(<CompareTray />, { route: '/compare' });
    expect(container.firstChild).toBeNull();
  });

  it('renders comparison products and rows on ComparePage', async () => {
    useCompareStore.getState().add({ productId: 1, categoryId: 1 });
    useCompareStore.getState().add({ productId: 2, categoryId: 1 });

    vi.spyOn(http, 'get').mockResolvedValueOnce({
      data: {
        success: true,
        data: {
          products: [
            {
              id: 1,
              name: 'Alpha Phone',
              slug: 'alpha-phone',
              image: { url: '/storage/catalog/products/1/main.jpg', alt: 'Alpha Phone' },
              brand: 'NovaTech',
              min_price_cents: 49900,
              rating_avg: 45,
              rating_count: 8,
            },
            {
              id: 2,
              name: 'Beta Phone',
              slug: 'beta-phone',
              image: { url: '/storage/catalog/products/2/main.jpg', alt: 'Beta Phone' },
              brand: 'PixelTech',
              min_price_cents: 59900,
              rating_avg: 47,
              rating_count: 14,
            },
          ],
          rows: [
            {
              key: 'brand',
              label: 'Brand',
              group: 'Brand',
              values: { '1': 'NovaTech', '2': 'PixelTech' },
              is_different: true,
            },
          ],
        },
        meta: { missing_ids: [] },
        errors: [],
      },
    });

    renderWithProviders(<ComparePage />, {
      route: '/compare',
      queryClient: new QueryClient({ defaultOptions: { queries: { retry: false } } }),
    });

    await waitFor(() => {
      expect(screen.getByText('Alpha Phone')).toBeInTheDocument();
      expect(screen.getByText('Beta Phone')).toBeInTheDocument();
    });
    expect(screen.getByAltText('Alpha Phone')).toHaveAttribute('src', '/storage/catalog/products/1/main.jpg');
    expect(screen.getByRole('rowheader', { name: 'Brand' })).toBeInTheDocument();
  });
});
