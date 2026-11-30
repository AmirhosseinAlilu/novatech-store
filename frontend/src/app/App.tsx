import { QueryClientProvider } from '@tanstack/react-query';
import { ReactQueryDevtools } from '@tanstack/react-query-devtools';
import { RouterProvider } from 'react-router';
import { Toaster } from '@/components/ui/Toast';
import { queryClient } from '@/lib/queryClient';
import { router } from '@/routes/router';
import { useCartMergeOnAuth } from '@/features/cart/useCartMerge';
import { OfflineBanner } from '@/components/common/OfflineBanner';
import ErrorBoundary from './ErrorBoundary';

function CartMergeBridge() {
  useCartMergeOnAuth();
  return null;
}

export default function App() {
  return (
    <ErrorBoundary>
      <QueryClientProvider client={queryClient}>
        <OfflineBanner />
        <CartMergeBridge />
        <RouterProvider router={router} />
        <Toaster />
        {import.meta.env.DEV && <ReactQueryDevtools initialIsOpen={false} />}
      </QueryClientProvider>
    </ErrorBoundary>
  );
}
