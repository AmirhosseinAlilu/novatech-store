import { describe, expect, it } from 'vitest';
import { isSafeInternalUrl } from './safeUrl';

describe('isSafeInternalUrl', () => {
  it('accepts a relative shop path', () => {
    expect(isSafeInternalUrl('/orders/ABC123')).toBe(true);
    expect(isSafeInternalUrl('/account/notifications?unread=1')).toBe(true);
    expect(isSafeInternalUrl('/')).toBe(true);
  });

  it('rejects protocol-relative URLs', () => {
    expect(isSafeInternalUrl('//evil.com/steal')).toBe(false);
    expect(isSafeInternalUrl('//localhost:5173/orders')).toBe(false);
  });

  it('rejects absolute URLs', () => {
    expect(isSafeInternalUrl('https://evil.com/steal')).toBe(false);
    expect(isSafeInternalUrl('http://localhost:5173/orders')).toBe(false);
  });

  it('rejects javascript: and other schemes', () => {
    expect(isSafeInternalUrl('javascript:alert(1)')).toBe(false);
    expect(isSafeInternalUrl('data:text/html,<script>')).toBe(false);
  });

  it('rejects empty, null and non-path input', () => {
    expect(isSafeInternalUrl('')).toBe(false);
    expect(isSafeInternalUrl(null)).toBe(false);
    expect(isSafeInternalUrl(undefined)).toBe(false);
    expect(isSafeInternalUrl('orders/ABC')).toBe(false);
  });

  it('accepts internal paths with fragments — reviews/questions anchors', () => {
    expect(isSafeInternalUrl('/products/x#reviews')).toBe(true);
    expect(isSafeInternalUrl('/products/x#questions')).toBe(true);
    expect(isSafeInternalUrl('/orders/ABC123#invoice')).toBe(true);
  });

  it('still rejects malicious urls that carry a fragment', () => {
    expect(isSafeInternalUrl('//evil.com/#reviews')).toBe(false);
    expect(isSafeInternalUrl('https://evil.com/#x')).toBe(false);
    expect(isSafeInternalUrl('javascript:alert(1)#')).toBe(false);
  });
});
