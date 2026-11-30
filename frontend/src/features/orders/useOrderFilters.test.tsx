import { describe, expect, it } from 'vitest';
import { renderHook, act } from '@testing-library/react';
import { MemoryRouter } from 'react-router';
import { useOrderFilters } from './useOrderFilters';
import type { ReactNode } from 'react';

const wrapper = (route: string) =>
  function Wrap({ children }: { children: ReactNode }) {
    return <MemoryRouter initialEntries={[route]}>{children}</MemoryRouter>;
  };

describe('useOrderFilters', () => {
  it('defaults to all/page 1 with no params', () => {
    const { result } = renderHook(() => useOrderFilters(), { wrapper: wrapper('/orders') });
    expect(result.current.filters).toEqual({ status: 'all', q: '', page: 1 });
  });

  it('parses a valid status, q and page from the URL', () => {
    const { result } = renderHook(() => useOrderFilters(), {
      wrapper: wrapper('/orders?status=shipped&q=ABC&page=3'),
    });
    expect(result.current.filters).toEqual({ status: 'shipped', q: 'ABC', page: 3 });
  });

  it('drops invalid values silently rather than failing', () => {
    const { result } = renderHook(() => useOrderFilters(), {
      wrapper: wrapper('/orders?status=bogus&page=-4'),
    });
    expect(result.current.filters.status).toBe('all');
    expect(result.current.filters.page).toBe(1);
  });

  it('resets the page when the status or search changes', () => {
    const { result } = renderHook(() => useOrderFilters(), {
      wrapper: wrapper('/orders?status=paid&page=3'),
    });

    act(() => result.current.setFilter({ status: 'cancelled' }));
    expect(result.current.filters.page).toBe(1);
    expect(result.current.filters.status).toBe('cancelled');
  });

  it('does not reset the page when only the page changes', () => {
    const { result } = renderHook(() => useOrderFilters(), {
      wrapper: wrapper('/orders?status=paid&page=3'),
    });

    act(() => result.current.setFilter({ page: 5 }));
    expect(result.current.filters.page).toBe(5);
    expect(result.current.filters.status).toBe('all');
  });
});
