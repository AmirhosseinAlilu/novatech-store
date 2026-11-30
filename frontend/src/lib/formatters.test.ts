import { describe, expect, it } from 'vitest';
import {
  formatCompact,
  formatDate,
  formatDateTime,
  formatNumber,
  formatPercent,
  formatPrice,
  toLatinDigits,
} from './formatters';

describe('toLatinDigits', () => {
  it('normalizes Persian and Arabic numerals to ASCII digits', () => {
    expect(toLatinDigits('۱۲۳۴۵۶۷۸۹۰')).toBe('1234567890');
    expect(toLatinDigits('٤٢')).toBe('42');
    expect(toLatinDigits(42)).toBe('42');
  });
});

describe('formatNumber', () => {
  it('formats with US thousands separators', () => {
    expect(formatNumber(1234567)).toBe('1,234,567');
    expect(formatNumber(null)).toBe('—');
  });
});

describe('formatPrice', () => {
  it('formats integer USD cents as USD currency', () => {
    expect(formatPrice(49900)).toBe('$499.00');
    expect(formatPrice(1299)).toBe('$12.99');
    expect(formatPrice(0)).toBe('$0.00');
  });

  it('omits the currency symbol when showUnit is false', () => {
    expect(formatPrice(49900, { showUnit: false })).toBe('499.00');
    expect(formatPrice(125000, { showUnit: false })).toBe('1,250.00');
  });

  it('returns an em-dash for null or undefined', () => {
    expect(formatPrice(null)).toBe('—');
    expect(formatPrice(undefined)).toBe('—');
  });
});

describe('formatPercent', () => {
  it('formats whole percentages cleanly', () => {
    expect(formatPercent(18)).toBe('18%');
    expect(formatPercent(0)).toBe('0%');
    expect(formatPercent(null)).toBe('—');
  });
});

describe('formatDate & formatDateTime', () => {
  it('formats Gregorian en-US dates cleanly', () => {
    const result = formatDate('2026-01-15T12:00:00Z');
    expect(result).toContain('2026');
    expect(result).toContain('Jan');
  });

  it('formats en-US timestamps cleanly', () => {
    const result = formatDateTime('2026-01-15T12:00:00Z');
    expect(result).toContain('2026');
    expect(result).toContain('Jan');
  });

  it('returns an em-dash for invalid dates', () => {
    expect(formatDate('not a date')).toBe('—');
    expect(formatDate(null)).toBe('—');
    expect(formatDateTime('bad')).toBe('—');
  });
});

describe('formatCompact', () => {
  it('compacts large numbers cleanly', () => {
    expect(formatCompact(1500)).toBe('1.5K');
    expect(formatCompact(1200000)).toBe('1.2M');
  });
});
