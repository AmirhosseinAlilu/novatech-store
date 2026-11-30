/**
 * Pure listing SEO canonical and robots resolver.
 *
 * Implements the exact same rules as the backend SeoMetaResolver, verified
 * against the shared canonical test vectors in `docs/seo/canonical-test-vectors.json`.
 */

const PRIVATE_ROUTES = [
  'cart',
  'checkout',
  'account',
  'orders',
  'wishlist',
  'compare',
  'login',
  'register',
  'forgot-password',
  'search',
  'payment',
  'admin',
];

const FILTER_KEYS = [
  'sort',
  'q',
  'category',
  'brand',
  'price_min',
  'price_max',
  'in_stock',
];

export interface ListingSeoResult {
  canonical: string;
  canonical_path: string;
  robots: string;
}

const DEFAULT_BASE_URL =
  import.meta.env.MODE === 'test'
    ? 'http://localhost:5173'
    : (typeof window !== 'undefined' && window.location?.origin ? window.location.origin : '');

export function buildListingSeo(
  input: string,
  baseUrl = DEFAULT_BASE_URL,
): ListingSeoResult {
  // Normalize base URL
  const normalizedBase = baseUrl.replace(/\/+$/, '');

  // Parse input
  const dummyBase = 'https://dummy.internal';
  const parsed = new URL(input, dummyBase);

  // Decode raw pathname then re-encode segments
  let rawPath = decodeURIComponent(parsed.pathname);

  // Normalize trailing slash except root
  if (rawPath.length > 1 && rawPath.endsWith('/')) {
    rawPath = rawPath.replace(/\/+$/, '');
  }

  const segments = rawPath.split('/').filter(Boolean);
  const firstSegment = segments[0] || '';

  // Encode each segment with encodeURIComponent
  const encodedPath = segments.length > 0
    ? '/' + segments.map((s) => encodeURIComponent(s)).join('/')
    : '/';

  // Check private routes
  if (PRIVATE_ROUTES.includes(firstSegment)) {
    return {
      canonical: `${normalizedBase}${encodedPath}`,
      canonical_path: encodedPath,
      robots: 'noindex,nofollow',
    };
  }

  // Check query parameters
  const params = parsed.searchParams;
  let hasFilters = false;
  for (const key of FILTER_KEYS) {
    const val = params.get(key);
    if (val !== null && val.trim() !== '') {
      hasFilters = true;
      break;
    }
  }

  const rawPage = params.get('page');
  const pageNum = rawPage ? parseInt(rawPage, 10) : 1;
  const hasPage = !isNaN(pageNum) && pageNum > 1;

  let canonicalPath = encodedPath;
  if (hasPage) {
    canonicalPath += `?page=${pageNum}`;
  }

  let robots = 'index,follow';
  if (hasFilters) {
    robots = 'noindex,follow';
  }

  return {
    canonical: `${normalizedBase}${canonicalPath}`,
    canonical_path: canonicalPath,
    robots,
  };
}
