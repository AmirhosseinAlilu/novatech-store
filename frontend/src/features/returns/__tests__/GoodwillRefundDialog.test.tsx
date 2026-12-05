import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { MemoryRouter } from 'react-router';
import { GoodwillRefundDialog } from '../components/GoodwillRefundDialog';
import { adminReturnsApi } from '../adminApi';

vi.mock('../adminApi', () => ({
  adminReturnsApi: {
    goodwillRefund: vi.fn(),
  },
}));

const createWrapper = () => {
  const queryClient = new QueryClient({
    defaultOptions: {
      queries: { retry: false },
      mutations: { retry: false },
    },
  });
  return ({ children }: { children: React.ReactNode }) => (
    <QueryClientProvider client={queryClient}>
      <MemoryRouter>{children}</MemoryRouter>
    </QueryClientProvider>
  );
};

describe('GoodwillRefundDialog', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('does not render when isOpen is false', () => {
    render(
      <GoodwillRefundDialog
        orderNumber="ORD-1001"
        orderTotalCents={10000}
        refundedTotalCents={2000}
        isOpen={false}
        onClose={vi.fn()}
      />,
      { wrapper: createWrapper() }
    );

    expect(screen.queryByText('Issue Goodwill Refund')).toBeNull();
  });

  it('renders order details and remaining refundable cap correctly', () => {
    render(
      <GoodwillRefundDialog
        orderNumber="ORD-1001"
        orderTotalCents={10000}
        refundedTotalCents={2000}
        isOpen={true}
        onClose={vi.fn()}
      />,
      { wrapper: createWrapper() }
    );

    expect(screen.getByText('ORD-1001')).toBeInTheDocument();
    expect(screen.getByText('Remaining Refundable Limit:')).toBeInTheDocument();
    expect(screen.getByText('$80.00')).toBeInTheDocument();
  });

  it('blocks submission and shows disabled state if amount exceeds remaining cap', async () => {
    render(
      <GoodwillRefundDialog
        orderNumber="ORD-1001"
        orderTotalCents={10000}
        refundedTotalCents={2000}
        isOpen={true}
        onClose={vi.fn()}
      />,
      { wrapper: createWrapper() }
    );

    // Remaining cap is $80.00 (8,000 cents); enter $90.00
    const input = screen.getByPlaceholderText('e.g. 25.00');
    await userEvent.type(input, '90');

    const submitBtn = screen.getByRole('button', { name: /Submit & Issue Refund/i });
    expect(submitBtn).toBeDisabled();
  });

  it('submits valid goodwill refund successfully', async () => {
    vi.mocked(adminReturnsApi.goodwillRefund).mockResolvedValueOnce({
      id: '99',
      order_id: 1001,
      order_number: 'ORD-1001',
      payment_id: 501,
      type: 'goodwill',
      amount: 5000,
      amount_cents: 5000,
      status: 'completed',
      status_label: 'Completed',
      method: 'gateway',
      attempts: 1,
      created_at: '2026-12-01T10:00:00Z',
    });

    const onClose = vi.fn();
    const onSuccess = vi.fn();

    render(
      <GoodwillRefundDialog
        orderNumber="ORD-1001"
        orderTotalCents={10000}
        refundedTotalCents={2000}
        isOpen={true}
        onClose={onClose}
        onSuccess={onSuccess}
      />,
      { wrapper: createWrapper() }
    );

    // Enter $50.00 (5,000 cents, within $80.00 cap)
    const input = screen.getByPlaceholderText('e.g. 25.00');
    await userEvent.type(input, '50');

    const submitBtn = screen.getByRole('button', { name: /Submit & Issue Refund/i });
    expect(submitBtn).not.toBeDisabled();
    fireEvent.click(submitBtn);

    await waitFor(() => {
      expect(adminReturnsApi.goodwillRefund).toHaveBeenCalledWith(
        'ORD-1001',
        expect.objectContaining({
          amount: 5000,
          reason: 'Shipping delay compensation',
        })
      );
      expect(onSuccess).toHaveBeenCalled();
      expect(onClose).toHaveBeenCalled();
    });
  });
});
