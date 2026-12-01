import { useState, useRef, useEffect } from 'react';
import { cn } from '@/lib/cn';
import { resolveMediaUrl } from '@/lib/media';
import { ImageOff } from 'lucide-react';

/**
 * In-memory cache of successfully loaded image URLs for the current session.
 * Eliminates loading spinner flashes when revisiting products, navigating back,
 * or re-rendering components.
 */
const globalImageCache = new Set<string>();

/**
 * Preload an image into browser memory and the in-memory cache.
 * Useful for hover prefetching or above-the-fold next slide prefetching.
 */
export function preloadImage(src: string): void {
  const resolved = resolveMediaUrl(src);
  if (!resolved || globalImageCache.has(resolved)) return;
  const img = new Image();
  img.decoding = 'async';
  img.src = resolved;
  img.onload = () => {
    globalImageCache.add(resolved);
  };
}

export function isImageCached(src: string): boolean {
  return globalImageCache.has(src);
}

/**
 * An image with manners — the one component that knows how an image loads.
 *
 * What it does for the page:
 *
 *   - in-memory session cache so previously loaded images display immediately without flashes;
 *   - `loading="lazy"` and `decoding="async"` by default, so off-screen grids don't waste bandwidth;
 *   - explicit aspect-ratio container preventing cumulative layout shift (CLS);
 *   - elegant loading spinner & shimmering skeleton while fetching, so raw
 *     alt text or broken glyphs never flash inside the container;
 *   - clean error fallback for broken URLs;
 *   - `alt` required for accessibility and SEO.
 */

export interface SmartImageProps extends React.ImgHTMLAttributes<HTMLImageElement> {
  src: string;
  alt: string;
  aspectRatio?: string;
  fallback?: React.ReactNode;
  imgClassName?: string;
}

export function SmartImage({
  src,
  alt,
  aspectRatio = '1/1',
  fallback,
  className,
  imgClassName,
  ...props
}: SmartImageProps) {
  const resolvedSrc = resolveMediaUrl(src);
  const isCached = Boolean(resolvedSrc && globalImageCache.has(resolvedSrc));
  const [status, setStatus] = useState<'loading' | 'loaded' | 'error'>(
    !resolvedSrc ? 'error' : isCached ? 'loaded' : 'loading'
  );
  const [prevSrc, setPrevSrc] = useState(resolvedSrc);
  const imgRef = useRef<HTMLImageElement>(null);

  if (prevSrc !== resolvedSrc) {
    setPrevSrc(resolvedSrc);
    const cachedNow = Boolean(resolvedSrc && globalImageCache.has(resolvedSrc));
    setStatus(!resolvedSrc ? 'error' : cachedNow ? 'loaded' : 'loading');
  }

  useEffect(() => {
    if (!resolvedSrc) {
      setStatus('error');
      return;
    }

    if (globalImageCache.has(resolvedSrc)) {
      setStatus('loaded');
      return;
    }

    if (imgRef.current?.complete) {
      if (imgRef.current.naturalWidth > 0) {
        globalImageCache.add(resolvedSrc);
        setStatus('loaded');
      } else {
        setStatus('error');
      }
    }
  }, [resolvedSrc]);

  if (status === 'error') {
    return (
      <div
        className={cn('flex items-center justify-center bg-neutral-100 text-neutral-300', className)}
        style={{ aspectRatio: aspectRatio || undefined }}
        role="img"
        aria-label={alt}
      >
        {fallback ?? <ImageOff className="size-6 sm:size-8" aria-hidden="true" />}
      </div>
    );
  }

  return (
    <div
      className={cn('relative overflow-hidden bg-neutral-100', className)}
      style={{ aspectRatio: aspectRatio || undefined }}
    >
      {/* Loading Skeleton / Spinner Overlay */}
      {status === 'loading' && (
        <div
          className="absolute inset-0 z-10 flex items-center justify-center bg-neutral-100"
          role="status"
          aria-label="Loading..."
        >
          <div className="relative flex items-center justify-center size-full animate-pulse bg-gradient-to-tr from-neutral-100 via-neutral-200/60 to-neutral-100">
            <svg
              className="w-1/4 h-1/4 max-w-7 max-h-7 min-w-4 min-h-4 animate-spin text-neutral-400"
              xmlns="http://www.w3.org/2000/svg"
              fill="none"
              viewBox="0 0 24 24"
              aria-hidden="true"
            >
              <circle
                className="opacity-25"
                cx="12"
                cy="12"
                r="10"
                stroke="currentColor"
                strokeWidth="3"
              />
              <path
                className="opacity-75"
                fill="currentColor"
                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
              />
            </svg>
          </div>
        </div>
      )}

      <img
        ref={imgRef}
        src={resolvedSrc}
        alt={alt}
        loading={props.loading ?? 'lazy'}
        decoding="async"
        fetchPriority={props.loading === 'eager' ? 'high' : 'auto'}
        className={cn(
          'size-full object-cover transition-opacity duration-300',
          status === 'loaded' ? 'opacity-100' : 'opacity-0',
          imgClassName,
        )}
        onLoad={(e) => {
          if (resolvedSrc) globalImageCache.add(resolvedSrc);
          setStatus('loaded');
          props.onLoad?.(e);
        }}
        onError={(e) => {
          setStatus('error');
          props.onError?.(e);
        }}
        {...props}
      />
    </div>
  );
}
