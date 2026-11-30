import { describe, it, expect, beforeEach } from 'vitest';
import { useCompareStore } from './compareStore';

describe('CF-04: CompareStore', () => {
  beforeEach(() => {
    useCompareStore.getState().clear();
  });

  it('starts with an empty compare list', () => {
    const state = useCompareStore.getState();
    expect(state.items).toEqual([]);
    expect(state.count()).toBe(0);
    expect(state.isFull()).toBe(false);
  });

  it('adds items with the same category up to 4 items', () => {
    const store = useCompareStore.getState();

    expect(store.add({ productId: 1, categoryId: 10 })).toBe(true);
    expect(store.add({ productId: 2, categoryId: 10 })).toBe(true);
    expect(store.add({ productId: 3, categoryId: 10 })).toBe(true);
    expect(store.add({ productId: 4, categoryId: 10 })).toBe(true);

    expect(useCompareStore.getState().count()).toBe(4);
    expect(useCompareStore.getState().isFull()).toBe(true);

    // 5th item cannot be added (full)
    expect(useCompareStore.getState().add({ productId: 5, categoryId: 10 })).toBe(false);
    expect(useCompareStore.getState().count()).toBe(4);
  });

  it('detects when an item from a different category requires confirmation', () => {
    const store = useCompareStore.getState();
    store.add({ productId: 1, categoryId: 10 });

    // Item from category 20 requires confirm
    const check = store.addOrReplace({ productId: 2, categoryId: 20 }, false);
    expect(check.needsConfirm).toBe(true);
    expect(check.ok).toBe(false);

    // When confirmed with replace=true, list is cleared and new item is added
    const replaced = store.addOrReplace({ productId: 2, categoryId: 20 }, true);
    expect(replaced.ok).toBe(true);
    expect(useCompareStore.getState().items).toEqual([{ productId: 2, categoryId: 20 }]);
    expect(useCompareStore.getState().categoryId).toBe(20);
  });

  it('removes item and resets category when empty', () => {
    const store = useCompareStore.getState();
    store.add({ productId: 1, categoryId: 10 });
    store.add({ productId: 2, categoryId: 10 });

    store.remove(1);
    expect(useCompareStore.getState().has(1)).toBe(false);
    expect(useCompareStore.getState().has(2)).toBe(true);

    store.remove(2);
    expect(useCompareStore.getState().items).toEqual([]);
    expect(useCompareStore.getState().categoryId).toBeNull();
  });
});
