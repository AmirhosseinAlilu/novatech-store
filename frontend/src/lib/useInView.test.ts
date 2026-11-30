import { describe, expect, it, vi, beforeEach, afterEach } from 'vitest';
import { renderHook } from '@testing-library/react';
import { useInView } from './useInView';

describe('useInView hook', () => {
  const originalObserver = window.IntersectionObserver;

  beforeEach(() => {
    // Provide Mock IntersectionObserver for jsdom
    class MockObserver {
      observe = vi.fn();
      unobserve = vi.fn();
      disconnect = vi.fn();
    }
    window.IntersectionObserver = MockObserver as unknown as typeof IntersectionObserver;
  });

  afterEach(() => {
    window.IntersectionObserver = originalObserver;
  });

  it('initializes inView as false and provides an element ref when supported', () => {
    const { result } = renderHook(() => useInView());

    expect(result.current.ref).toBeDefined();
    expect(result.current.inView).toBe(false);
  });

  it('falls back to inView=true if IntersectionObserver is undefined', () => {
    // @ts-expect-error test fallback
    delete window.IntersectionObserver;

    const { result } = renderHook(() => useInView());
    expect(result.current.inView).toBe(true);
  });
});
