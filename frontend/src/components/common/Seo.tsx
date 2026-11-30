import { useEffect } from 'react';
import { env } from '@/lib/env';
import type { SeoPayload } from '@/features/blog/types';

/**
 * Universal SEO component for head tags, social cards, canonicals, and JSON-LD.
 *
 * Cleans up any server-injected `[data-seo-ssr]` tags on mount to avoid duplicates,
 * supports both granular props and complete `SeoPayload` payloads from the backend.
 */
export interface SeoProps {
  title?: string;
  description?: string | null;
  canonical?: string;
  robots?: string;
  noindex?: boolean;
  ogType?: string;
  ogImage?: string | null;
  ogTitle?: string;
  ogDescription?: string | null;
  twitterCard?: string;
  twitterTitle?: string;
  twitterDescription?: string | null;
  twitterImage?: string | null;
  jsonLd?: Array<Record<string, unknown>>;
  seo?: SeoPayload;
}

export function Seo({
  title,
  description,
  canonical,
  robots,
  noindex = false,
  ogType,
  ogImage,
  ogTitle,
  ogDescription,
  twitterCard,
  twitterTitle,
  twitterDescription,
  twitterImage,
  jsonLd,
  seo,
}: SeoProps) {
  const appName = env.VITE_APP_NAME || 'NovaTech Store';

  // Compute values giving precedence to explicit props over seo payload
  const effectiveTitle = title ?? seo?.title ?? appName;
  const fullTitle = effectiveTitle.includes(appName) ? effectiveTitle : `${effectiveTitle} — ${appName}`;

  const effectiveDescription = description ?? seo?.description ?? null;
  const effectiveCanonical = canonical ?? seo?.canonical ?? window.location.href;
  const effectiveRobots = noindex ? 'noindex,nofollow' : (robots ?? seo?.robots ?? 'index,follow');

  const effectiveOgType = ogType ?? seo?.og?.type ?? 'website';
  const rawOgImage = ogImage ?? seo?.og?.image ?? seo?.og_image ?? null;
  const effectiveOgImage =
    typeof rawOgImage === 'object' && rawOgImage !== null
      ? (rawOgImage as { url?: string }).url ?? null
      : typeof rawOgImage === 'string'
      ? rawOgImage
      : null;

  const effectiveOgTitle = ogTitle ?? seo?.og?.title ?? fullTitle;
  const effectiveOgDescription = ogDescription ?? seo?.og?.description ?? effectiveDescription;

  const effectiveTwitterCard = twitterCard ?? seo?.twitter?.card ?? 'summary_large_image';
  const effectiveTwitterTitle = twitterTitle ?? seo?.twitter?.title ?? fullTitle;
  const effectiveTwitterDescription = twitterDescription ?? seo?.twitter?.description ?? effectiveDescription;

  const rawTwitterImage = twitterImage ?? seo?.twitter?.image ?? effectiveOgImage;
  const effectiveTwitterImage =
    typeof rawTwitterImage === 'object' && rawTwitterImage !== null
      ? (rawTwitterImage as { url?: string }).url ?? null
      : typeof rawTwitterImage === 'string'
      ? rawTwitterImage
      : null;

  const effectiveJsonLd = jsonLd ?? seo?.json_ld ?? null;

  // Cleanup server-side SSR injected tags upon client mount
  useEffect(() => {
    const ssrElements = document.querySelectorAll('[data-seo-ssr]');
    ssrElements.forEach((el) => el.remove());
  }, []);

  // Update document.title
  useEffect(() => {
    document.title = fullTitle;
  }, [fullTitle]);

  // Manage JSON-LD script tag in head
  useEffect(() => {
    if (!effectiveJsonLd || effectiveJsonLd.length === 0) {
      return;
    }

    const scriptId = 'client-seo-jsonld';
    let script = document.getElementById(scriptId) as HTMLScriptElement | null;
    if (!script) {
      script = document.createElement('script');
      script.id = scriptId;
      script.type = 'application/ld+json';
      document.head.appendChild(script);
    }

    script.textContent = JSON.stringify(effectiveJsonLd);

    return () => {
      const existing = document.getElementById(scriptId);
      if (existing) {
        existing.remove();
      }
    };
  }, [effectiveJsonLd]);

  return (
    <>
      <title>{fullTitle}</title>
      {effectiveDescription && <meta name="description" content={effectiveDescription} />}
      <link rel="canonical" href={effectiveCanonical} />
      <meta name="robots" content={effectiveRobots} />

      {/* Open Graph */}
      <meta property="og:type" content={effectiveOgType} />
      <meta property="og:title" content={effectiveOgTitle} />
      {effectiveDescription && <meta property="og:description" content={effectiveOgDescription || ''} />}
      <meta property="og:url" content={effectiveCanonical} />
      {effectiveOgImage && <meta property="og:image" content={effectiveOgImage} />}

      {/* Twitter */}
      <meta name="twitter:card" content={effectiveTwitterCard} />
      <meta name="twitter:title" content={effectiveTwitterTitle} />
      {effectiveDescription && <meta name="twitter:description" content={effectiveTwitterDescription || ''} />}
      {effectiveTwitterImage && <meta name="twitter:image" content={effectiveTwitterImage} />}
    </>
  );
}
