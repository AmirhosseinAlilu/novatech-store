import { useEffect, useRef, useState } from 'react';

/**
 * Lightweight viewport intersection hook to defer off-screen queries and rendering.
 */
export function useInView<T extends HTMLElement = HTMLDivElement>(
  options: IntersectionObserverInit = { rootMargin: '200px' }
) {
  const ref = useRef<T | null>(null);
  const isSupported = typeof window !== 'undefined' && typeof window.IntersectionObserver !== 'undefined';
  const [inView, setInView] = useState(!isSupported);

  useEffect(() => {
    if (!isSupported) {
      setInView(true);
      return;
    }

    const el = ref.current;
    if (!el) return;

    const observer = new IntersectionObserver(([entry]) => {
      if (entry?.isIntersecting) {
        setInView(true);
        observer.disconnect();
      }
    }, options);

    observer.observe(el);

    return () => {
      observer.disconnect();
    };
  }, [isSupported, options.root, options.rootMargin, options.threshold]);

  return { ref, inView };
}
