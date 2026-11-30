import { type ReactNode } from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, type RenderOptions } from '@testing-library/react';
import { MemoryRouter } from 'react-router';

/**
 * The test renderer — a React component wrapped in the providers it needs.
 *
 * A component that uses TanStack Query or React Router has to render inside
 * their contexts; this wraps the render call in the real providers so the
 * test exercises the real data path, not a mock of the framework itself.
 */
export function renderWithProviders(
  ui: ReactNode,
  {
    route = '/',
    queryClient = new QueryClient({
      defaultOptions: { queries: { retry: false } },
    }),
    ...options
  }: RenderOptions & { route?: string; queryClient?: QueryClient } = {},
) {
  return render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter initialEntries={[route]}>{ui}</MemoryRouter>
    </QueryClientProvider>,
    options,
  );
}
