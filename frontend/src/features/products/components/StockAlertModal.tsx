import { useState } from 'react';
import { useCurrentUser } from '@/features/auth/queries';
import { useSubscribeStockAlert } from '@/features/messaging/queries';
import { Dialog } from '@/components/ui/Dialog';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { FormField } from '@/components/ui/FormField';
import { toLatinDigits } from '@/lib/formatters';
import { toastStore } from '@/stores/toastStore';

interface StockAlertModalProps {
  productId: number;
  productName: string;
  variantId?: number;
  className?: string;
}

function isValidInternationalPhone(raw: string): boolean {
  const cleaned = toLatinDigits(raw).replace(/[\s\-().]/g, '');
  return /^(?:\+?[1-9]\d{6,14}|00[1-9]\d{6,14}|[2-9]\d{9})$/.test(cleaned);
}

export function StockAlertModal({
  productId,
  productName,
  variantId,
  className,
}: StockAlertModalProps) {
  const { data: user } = useCurrentUser();
  const subscribeMutation = useSubscribeStockAlert();

  const [isOpen, setIsOpen] = useState(false);
  const [phone, setPhone] = useState(user?.verified_phone || '');
  const [isSubscribed, setIsSubscribed] = useState(false);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    const cleanPhone = toLatinDigits(phone).trim();

    if (!user?.verified_phone && !cleanPhone) {
      toastStore.getState().error('Please enter your phone number.');
      return;
    }

    if (cleanPhone && !isValidInternationalPhone(cleanPhone)) {
      toastStore.getState().error('Enter a valid US or E.164 phone number (e.g. +15552345678).');
      return;
    }

    try {
      await subscribeMutation.mutateAsync({
        productId,
        phone: cleanPhone || undefined,
        variantId,
      });
      setIsSubscribed(true);
      setIsOpen(false);
      toastStore.getState().success("You're subscribed! We'll text you as soon as this item is back in stock.");
    } catch (err: unknown) {
      const message = err instanceof Error ? err.message : 'Unable to register your back-in-stock alert.';
      toastStore.getState().error(message);
    }
  };

  return (
    <>
      <Button
        variant="secondary"
        onClick={() => setIsOpen(true)}
        disabled={isSubscribed}
        className={`w-full gap-2 border-primary-500 text-primary-600 hover:bg-primary-50 dark:border-primary-400 dark:text-primary-400 dark:hover:bg-primary-950/30 ${className || ''}`}
      >
        <svg
          className="h-4 w-4"
          fill="none"
          viewBox="0 0 24 24"
          stroke="currentColor"
          aria-hidden="true"
        >
          <path
            strokeLinecap="round"
            strokeLinejoin="round"
            strokeWidth={2}
            d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"
          />
        </svg>
        {isSubscribed ? 'Back-in-Stock Alert Active' : 'Notify Me When Back in Stock'}
      </Button>

      <Dialog
        open={isOpen}
        onClose={() => setIsOpen(false)}
        title="Back-in-Stock SMS Alert"
      >
        <form onSubmit={handleSubmit} className="flex flex-col gap-4">
          <p className="text-xs text-muted-foreground">
            <strong className="text-foreground">{productName}</strong> is currently out of stock. Enter your
            phone number below to receive an SMS alert the moment inventory is replenished.
          </p>

          <FormField
            label="SMS Phone Number"
            htmlFor="stock-alert-phone"
            required={!user?.verified_phone}
          >
            <Input
              id="stock-alert-phone"
              type="tel"
              ltr
              placeholder="+1 (555) 234-5678"
              value={phone}
              onChange={(e) => setPhone(e.target.value)}
              autoFocus={!user?.verified_phone}
            />
          </FormField>

          <div className="mt-2 flex justify-end gap-2">
            <Button
              type="button"
              variant="secondary"
              onClick={() => setIsOpen(false)}
            >
              Cancel
            </Button>
            <Button
              type="submit"
              loading={subscribeMutation.isPending}
            >
              Notify Me
            </Button>
          </div>
        </form>
      </Dialog>
    </>
  );
}
