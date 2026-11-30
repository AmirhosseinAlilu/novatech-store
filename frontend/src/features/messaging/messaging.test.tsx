import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { MemoryRouter } from 'react-router';
import { OtpInput } from '@/features/auth/components/OtpInput';
import { StockAlertModal } from '@/features/products/components/StockAlertModal';
import { messagingApi } from './api';

const createWrapper = () => {
  const queryClient = new QueryClient({
    defaultOptions: {
      queries: { retry: false },
    },
  });
  return ({ children }: { children: React.ReactNode }) => (
    <QueryClientProvider client={queryClient}>
      <MemoryRouter>{children}</MemoryRouter>
    </QueryClientProvider>
  );
};

describe('Messaging Frontend Components (M5)', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  describe('OtpInput', () => {
    it('renders exactly 6 digit input boxes', () => {
      const onChange = vi.fn();
      render(<OtpInput value="" onChange={onChange} length={6} />);

      const inputs = screen.getAllByRole('textbox');
      expect(inputs).toHaveLength(6);
    });

    it('handles typing and triggers onChange with single character', async () => {
      const onChange = vi.fn();
      render(<OtpInput value="" onChange={onChange} length={6} />);

      const inputs = screen.getAllByRole('textbox');
      fireEvent.change(inputs[0]!, { target: { value: '5' } });

      expect(onChange).toHaveBeenCalledWith('5');
    });

    it('converts Persian digits into English digits', async () => {
      const onChange = vi.fn();
      render(<OtpInput value="" onChange={onChange} length={6} />);

      const inputs = screen.getAllByRole('textbox');
      fireEvent.change(inputs[0]!, { target: { value: '۳' } }); // Persian 3

      expect(onChange).toHaveBeenCalledWith('3');
    });

    it('distributes pasted text across boxes', async () => {
      const onChange = vi.fn();
      render(<OtpInput value="" onChange={onChange} length={6} />);

      const inputs = screen.getAllByRole('textbox');
      fireEvent.paste(inputs[0]!, {
        clipboardData: {
          getData: () => '123456',
        },
      });

      expect(onChange).toHaveBeenCalledWith('123456');
    });
  });

  describe('StockAlertModal', () => {
    it('renders the trigger button and opens dialog on click', async () => {
      render(
        <StockAlertModal
          productId={101}
          productName="RTX 4090 Graphics Card"
        />,
        { wrapper: createWrapper() }
      );

      const triggerBtn = screen.getByRole('button', { name: /Notify Me When Back in Stock/i });
      expect(triggerBtn).toBeInTheDocument();

      await userEvent.click(triggerBtn);

      expect(screen.getByText(/Back-in-Stock SMS Alert/i)).toBeInTheDocument();
      expect(screen.getByText(/RTX 4090 Graphics Card/i)).toBeInTheDocument();
    });

    it('submits stock alert request with valid phone', async () => {
      const spy = vi.spyOn(messagingApi, 'subscribeStockAlert').mockResolvedValue({
        id: 1,
        product_id: 101,
        phone_masked: '+1555***3456',
        status: 'pending',
        expires_at: '2026-12-01',
        created_at: '2026-10-29',
      });

      render(
        <StockAlertModal
          productId={101}
          productName="Smartphone"
        />,
        { wrapper: createWrapper() }
      );

      await userEvent.click(screen.getByRole('button', { name: /Notify Me When Back in Stock/i }));

      const phoneInput = screen.getByLabelText(/SMS Phone Number/i);
      await userEvent.type(phoneInput, '+15551234567');

      const submitBtn = screen.getByRole('button', { name: /^Notify Me$/i });
      await userEvent.click(submitBtn);

      await waitFor(() => {
        expect(spy).toHaveBeenCalledWith(101, '+15551234567', undefined);
      });
    });
  });
});
