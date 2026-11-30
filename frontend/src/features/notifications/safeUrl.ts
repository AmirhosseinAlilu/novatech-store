/**
 * Whether a notification's `url` is safe to navigate to.
 *
 * A bell entry is only ever meant to bring the customer back inside the
 * shop — a path that goes anywhere else (absolute scheme, protocol-relative
 * host, `javascript:`) is dropped rather than navigated. The API already
 * strips these server-side; this is the client-side second check, because
 * the response is untrusted data until proven otherwise.
 */
export function isSafeInternalUrl(url: string | null | undefined): url is string {
  if (!url) {
    return false;
  }
  // Must start with a single `/` — `//host` is a protocol-relative absolute
  // URL, not an internal path.
  if (!url.startsWith('/') || url.startsWith('//')) {
    return false;
  }
  // No scheme, no `javascript:` — a relative path only.
  if (/^[a-zA-Z][a-zA-Z0-9+.-]*:/.test(url)) {
    return false;
  }
  return true;
}
