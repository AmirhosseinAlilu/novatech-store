import { describe, it, expect, beforeEach } from 'vitest';
import { useReturnDraftStore } from '../useReturnDraftStore';

describe('useReturnDraftStore', () => {
  beforeEach(() => {
    useReturnDraftStore.getState().reset();
  });

  it('initializes with default state', () => {
    const state = useReturnDraftStore.getState();
    expect(state.step).toBe(1);
    expect(state.orderNumber).toBeNull();
    expect(state.items).toEqual({});
    expect(state.images).toEqual([]);
  });

  it('can select, update and remove return items', () => {
    const store = useReturnDraftStore.getState();

    store.selectItem({
      order_item_id: 101,
      product_name: 'Smartphone',
      unit_price: 15_000,
      max_quantity: 3,
      quantity: 1,
      reason_code: 'defective',
      condition: 'opened_unused',
    });

    expect(useReturnDraftStore.getState().items[101]).toBeDefined();
    expect(useReturnDraftStore.getState().items[101]?.quantity).toBe(1);

    store.updateItemQuantity(101, 2);
    expect(useReturnDraftStore.getState().items[101]?.quantity).toBe(2);

    // Caps at max_quantity
    store.updateItemQuantity(101, 10);
    expect(useReturnDraftStore.getState().items[101]?.quantity).toBe(3);

    store.updateItemReason(101, 'damaged_in_transit');
    expect(useReturnDraftStore.getState().items[101]?.reason_code).toBe('damaged_in_transit');

    store.updateItemCondition(101, 'damaged');
    expect(useReturnDraftStore.getState().items[101]?.condition).toBe('damaged');

    store.removeItem(101);
    expect(useReturnDraftStore.getState().items[101]).toBeUndefined();
  });

  it('manages uploaded images and step progression', () => {
    const store = useReturnDraftStore.getState();

    store.addImage({
      id: 1,
      file_name: 'evidence.jpg',
      file_size: 1024,
      mime_type: 'image/jpeg',
      preview_url: 'http://localhost/evidence.jpg',
    });

    expect(useReturnDraftStore.getState().images).toHaveLength(1);

    store.setStep(2);
    expect(useReturnDraftStore.getState().step).toBe(2);

    store.setCustomerNote('Package arrived with box damage on delivery');
    expect(useReturnDraftStore.getState().customerNote).toBe('Package arrived with box damage on delivery');

    store.removeImage(1);
    expect(useReturnDraftStore.getState().images).toHaveLength(0);

    store.reset();
    expect(useReturnDraftStore.getState().step).toBe(1);
    expect(useReturnDraftStore.getState().customerNote).toBe('');
  });
});
