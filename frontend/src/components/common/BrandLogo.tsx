import { useId } from 'react';
import { cn } from '@/lib/cn';

interface BrandLogoProps {
  className?: string;
}

/**
 * NovaTech Store vector emblem shared between Header and Footer.
 */
export function BrandLogo({ className }: BrandLogoProps) {
  const uid = useId();
  const bgId = `nt-bg-${uid}`;
  const sparkId = `nt-spark-${uid}`;

  return (
    <svg
      xmlns="http://www.w3.org/2000/svg"
      viewBox="0 0 64 64"
      fill="none"
      aria-hidden="true"
      className={cn('size-8 shrink-0', className)}
    >
      <defs>
        <linearGradient id={bgId} x1="8" y1="6" x2="56" y2="58" gradientUnits="userSpaceOnUse">
          <stop offset="0%" stopColor="#2563EB" />
          <stop offset="100%" stopColor="#4F46E5" />
        </linearGradient>
        <linearGradient id={sparkId} x1="40" y1="12" x2="52" y2="24" gradientUnits="userSpaceOnUse">
          <stop offset="0%" stopColor="#7DD3FC" />
          <stop offset="100%" stopColor="#38BDF8" />
        </linearGradient>
      </defs>
      <rect x="2" y="2" width="60" height="60" rx="16" fill={`url(#${bgId})`} />
      <rect x="2.75" y="2.75" width="58.5" height="58.5" rx="15.25" stroke="#FFFFFF" strokeOpacity="0.18" strokeWidth="1.5" />
      <path
        d="M19 46V19.5C19 18.12 20.12 17 21.5 17H24.2C25.25 17 26.23 17.53 26.8 18.42L38.5 36.7V25.5C38.5 23.84 39.84 22.5 41.5 22.5H42.5C43.88 22.5 45 23.62 45 25V44.5C45 45.88 43.88 47 42.5 47H39.8C38.75 47 37.77 46.47 37.2 45.58L25.5 27.3V46C25.5 46.83 24.83 47.5 24 47.5H20.5C19.67 47.5 19 46.83 19 46Z"
        fill="#FFFFFF"
      />
      <path
        d="M42.5 13L44.2 17.3L48.5 19L44.2 20.7L42.5 25L40.8 20.7L36.5 19L40.8 17.3L42.5 13Z"
        fill={`url(#${sparkId})`}
      />
    </svg>
  );
}
