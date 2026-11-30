import { useEffect, useState } from 'react';
import { WifiOff, Wifi } from 'lucide-react';
import { cn } from '@/lib/cn';

/**
 * Top-level status banner announcing internet connection loss to the user.
 *
 * Implements accessible live status announcements (`role="status"`, `aria-live="polite"`),
 * smooth slide/fade transition (Emil Kowalski UI principles), and logical CSS classes.
 */
export function OfflineBanner() {
  const [isOffline, setIsOffline] = useState(
    typeof navigator !== 'undefined' ? !navigator.onLine : false
  );
  const [showRestored, setShowRestored] = useState(false);

  useEffect(() => {
    function handleOnline() {
      setIsOffline(false);
      setShowRestored(true);
      const timer = setTimeout(() => setShowRestored(false), 3000);
      return () => clearTimeout(timer);
    }

    function handleOffline() {
      setIsOffline(true);
      setShowRestored(false);
    }

    window.addEventListener('online', handleOnline);
    window.addEventListener('offline', handleOffline);

    return () => {
      window.removeEventListener('online', handleOnline);
      window.removeEventListener('offline', handleOffline);
    };
  }, []);

  if (!isOffline && !showRestored) {
    return null;
  }

  return (
    <div
      role="status"
      aria-live="polite"
      className={cn(
        'w-full px-4 py-2 text-center text-xs sm:text-sm font-medium transition-all duration-300 ease-in-out flex items-center justify-center gap-2 sticky top-0 z-50 shadow-sm',
        isOffline
          ? 'bg-amber-500 text-amber-950 border-b border-amber-600/30'
          : 'bg-emerald-600 text-white border-b border-emerald-700/30'
      )}
    >
      {isOffline ? (
        <>
          <WifiOff className="size-4 shrink-0" aria-hidden="true" />
          <span>You are offline. Some features may be unavailable.</span>
        </>
      ) : (
        <>
          <Wifi className="size-4 shrink-0" aria-hidden="true" />
          <span>Back online.</span>
        </>
      )}
    </div>
  );
}
