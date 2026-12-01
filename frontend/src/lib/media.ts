/**
 * Normalize same-host storage URLs to relative paths when the API runs on a
 * different local port (e.g. :8000 behind Vite :5173/:5175) so assets route
 * through the active origin's static proxy/middleware without CORS/ORB stalls.
 */
export function resolveMediaUrl(url: string | null | undefined): string {
  if (!url) return '';
  if (typeof window === 'undefined' || !url.includes('/storage/')) {
    return url;
  }

  try {
    const parsed = new URL(url, window.location.origin);
    if (parsed.pathname.startsWith('/storage/')) {
      const sameHostDifferentPort =
        parsed.hostname === window.location.hostname && parsed.port !== window.location.port;

      if (parsed.origin === window.location.origin || sameHostDifferentPort) {
        return `${parsed.pathname}${parsed.search}`;
      }
    }
  } catch {
    return url;
  }

  return url;
}
