import { describe, it, expect, beforeEach } from 'vitest';
import { useGuestCartStore } from './guestCartStore';

describe('CF-03: GuestCartStore', () => {
  beforeEach(() => {
    useGuestCartStore.getState().clear();
  });

  it('starts with an empty cart and count of 0', () => {
    const state = useGuestCartStore.getState();
    expect(state.lines).toEqual([]);
    expect(state.count()).toBe(0);
  });

  it('adds items to the cart and accumulates count', () => {
    const store = useGuestCartStore.getState();
    store.add(101, 2);

    expect(useGuestCartStore.getState().lines).toEqual([{ variantId: 101, quantity: 2 }]);
    expect(useGuestCartStore.getState().count()).toBe(2);

    // Add more of the same variant -> accumulates up to max
    useGuestCartStore.getState().add(101, 3);
    expect(useGuestCartStore.getState().lines).toEqual([{ variantId: 101, quantity: 5 }]);
    expect(useGuestCartStore.getState().count()).toBe(5);

    // Add different variant
    useGuestCartStore.getState().add(202, 1);
    expect(useGuestCartStore.getState().lines).toHaveLength(2);
    expect(useGuestCartStore.getState().count()).toBe(6);
  });

  it('caps individual line quantity at maximum 10', () => {
    const store = useGuestCartStore.getState();
    store.add(101, 8);
    store.add(101, 5); // 8 + 5 = 13 -> capped at 10

    expect(useGuestCartStore.getState().lines).toEqual([{ variantId: 101, quantity: 10 }]);
  });

  it('updates line quantity directly and removes item if quantity < 1', () => {
    const store = useGuestCartStore.getState();
    store.add(101, 3);
    store.update(101, 7);

    expect(useGuestCartStore.getState().lines).toEqual([{ variantId: 101, quantity: 7 }]);

    // Update with 0 removes the item from cart
    store.update(101, 0);
    expect(useGuestCartStore.getState().lines).toEqual([]);
  });

  it('removes lines and clears cart', () => {
    const store = useGuestCartStore.getState();
    store.add(101, 2);
    store.add(202, 3);

    store.remove(101);
    expect(useGuestCartStore.getState().lines).toEqual([{ variantId: 202, quantity: 3 }]);

    store.clear();
    expect(useGuestCartStore.getState().lines).toEqual([]);
    expect(useGuestCartStore.getState().count()).toBe(0);
  });
});
