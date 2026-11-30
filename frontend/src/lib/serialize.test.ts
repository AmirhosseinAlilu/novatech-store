import { describe, expect, it } from 'vitest';
import { serializeProductFilters } from './serialize';

describe('serializeProductFilters', () => {
  it('serializes scalars', () => {
    const params = serializeProductFilters({
      q: 'headphones',
      category: 'audio-video',
      price_min: 1000,
      price_max: 5000,
      page: 2,
      per_page: 24,
    });

    expect(params.get('q')).toBe('headphones');
    expect(params.get('category')).toBe('audio-video');
    expect(params.get('price_min')).toBe('1000');
    expect(params.get('price_max')).toBe('5000');
    expect(params.get('page')).toBe('2');
    expect(params.get('per_page')).toBe('24');
  });

  it('serializes brands comma-joined', () => {
    const params = serializeProductFilters({ brand: ['acme', 'zeta'] });
    expect(params.get('brand')).toBe('acme,zeta');
  });

  it('serializes a single brand', () => {
    const params = serializeProductFilters({ brand: 'acme' });
    expect(params.get('brand')).toBe('acme');
  });

  it('serializes booleans as 1/0', () => {
    const params = serializeProductFilters({ in_stock: true });
    expect(params.get('in_stock')).toBe('1');

    const params2 = serializeProductFilters({ in_stock: false });
    expect(params2.get('in_stock')).toBe('0');
  });

  it('serializes attribute filters', () => {
    const params = serializeProductFilters({
      attr: {
        color: ['black', 'blue'],
        storage: ['128gb'],
      },
    });

    expect(params.get('attr[color]')).toBe('black,blue');
    expect(params.get('attr[storage]')).toBe('128gb');
  });

  it('drops empty values', () => {
    const params = serializeProductFilters({
      q: '',
      brand: [],
      attr: { color: [] },
    });

    expect(params.has('q')).toBe(false);
    expect(params.has('brand')).toBe(false);
    expect(params.has('attr[color]')).toBe(false);
  });

  it('drops null and undefined', () => {
    const params = serializeProductFilters({
      price_min: null,
      price_max: undefined,
    });

    expect(params.has('price_min')).toBe(false);
    expect(params.has('price_max')).toBe(false);
  });

  it('handles the sort param', () => {
    const params = serializeProductFilters({ sort: 'price_asc' });
    expect(params.get('sort')).toBe('price_asc');
  });
});
