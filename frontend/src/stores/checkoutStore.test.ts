import { beforeEach, describe, expect, it } from 'vitest';
import { useCheckoutStore } from './checkoutStore';

const initial = () => useCheckoutStore.getState();

describe('checkoutStore', () => {
  beforeEach(() => {
    useCheckoutStore.getState().reset();
  });

  it('starts on the address step with a fresh idempotency key', () => {
    expect(initial().step).toBe('address');
    expect(initial().idempotencyKey).toBeTruthy();
  });

  it('keeps the idempotency key stable across field updates', () => {
    const key = initial().idempotencyKey;
    useCheckoutStore.getState().setAddressId(3);
    useCheckoutStore.getState().setShippingMethod('std');
    useCheckoutStore.getState().setCouponCode('OFF10');
    expect(initial().idempotencyKey).toBe(key);
  });

  it('rotates the idempotency key on reset', () => {
    const key = initial().idempotencyKey;
    useCheckoutStore.getState().reset();
    expect(initial().idempotencyKey).not.toBe(key);
    expect(initial().step).toBe('address');
    expect(initial().addressId).toBeNull();
  });
});
