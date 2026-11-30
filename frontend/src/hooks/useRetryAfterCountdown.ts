import { useState, useEffect, useCallback } from 'react';
import { ApiError } from '@/lib/http';

/**
 * Hook to manage temporary submission lockouts when receiving HTTP 429 Too Many Requests
 * with a Retry-After header.
 */
export function useRetryAfterCountdown() {
  const [secondsLeft, setSecondsLeft] = useState<number>(0);

  useEffect(() => {
    if (secondsLeft <= 0) return;

    const timer = setInterval(() => {
      setSecondsLeft((prev) => Math.max(0, prev - 1));
    }, 1000);

    return () => clearInterval(timer);
  }, [secondsLeft]);

  const handleApiError = useCallback((error: unknown): boolean => {
    if (error instanceof ApiError && error.status === 429 && error.retryAfter && error.retryAfter > 0) {
      setSecondsLeft(error.retryAfter);
      return true;
    }
    return false;
  }, []);

  return {
    secondsLeft,
    isLocked: secondsLeft > 0,
    lockMessage: secondsLeft > 0 ? `Please try again in ${secondsLeft} seconds.` : null,
    handleApiError,
    reset: () => setSecondsLeft(0),
  };
}
