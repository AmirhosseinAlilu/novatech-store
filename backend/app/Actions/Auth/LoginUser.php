<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Verify credentials against the session guard and sign the user in.
 *
 * Security controls:
 * - Throttle per email+IP: 5 attempts per minute.
 * - Progressive lockout per email: 10 failed attempts within 15 minutes triggers a 429.
 * - Timing equalization: non-existent email performs a dummy Hash::check to equalize response time.
 * - Security event logging to the dedicated security channel (passwords strictly excluded).
 * - Session ID regeneration on login to prevent session fixation.
 */
final class LoginUser
{
    private const MAX_ATTEMPTS = 5;
    private const DECAY_SECONDS = 60;

    private const PROGRESSIVE_MAX_ATTEMPTS = 10;
    private const PROGRESSIVE_DECAY_SECONDS = 900; // 15 minutes

    /** Dummy bcrypt hash used for timing equalization when user doesn't exist */
    private const DUMMY_HASH = '$2y$10$e8wE4zLpU9PqT0uV6rYhYeD4W9p0L6kE1yR8xT5uV4wZ7qP2sA9e.';

    /**
     * @param  array{email: string, password: string, remember?: bool}  $credentials
     */
    public function execute(array $credentials, Request $request): User
    {
        $normalizedEmail = Str::lower(trim($credentials['email']));

        $this->ensureIsNotRateLimited($request, $normalizedEmail);

        // Pre-check user existence for timing equalization
        $existingUser = User::where('email', $normalizedEmail)->first();
        if (! $existingUser) {
            // Equalize timing so non-existent account doesn't return instantly
            Hash::check($credentials['password'], self::DUMMY_HASH);
        }

        $attempted = Auth::guard('web')->attempt(
            ['email' => $normalizedEmail, 'password' => $credentials['password']],
            (bool) ($credentials['remember'] ?? false),
        );

        if (! $attempted) {
            $this->recordFailedAttempt($request, $normalizedEmail);

            // One unified message for non-existent address and wrong password
            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        $this->clearRateLimits($request, $normalizedEmail);

        // Session fixation protection: regenerate session ID
        $request->session()->regenerate();

        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            throw new LogicException('The [web] guard resolved no user after a successful attempt.');
        }

        // Log successful login to security channel (IP hashed with APP_KEY)
        Log::channel('security')->info('Successful login', [
            'user_id' => $user->id,
            'ip_hash' => hash('sha256', (string) $request->ip() . (string) config('app.key')),
        ]);

        return $user;
    }

    private function ensureIsNotRateLimited(Request $request, string $email): void
    {
        // 1. Check progressive lockout per email (10 attempts / 15 mins)
        $progressiveKey = $this->progressiveThrottleKey($email);
        if (RateLimiter::tooManyAttempts($progressiveKey, self::PROGRESSIVE_MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($progressiveKey);
            throw new TooManyRequestsHttpException(
                $seconds,
                sprintf('Account temporarily locked due to excessive failed attempts. Please try again in %d seconds.', $seconds),
            );
        }

        // 2. Check standard rate limit per email+IP (5 attempts / 1 min)
        $key = $this->throttleKey($request, $email);
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);
            throw new TooManyRequestsHttpException(
                $seconds,
                sprintf('Too many login attempts. Please try again in %d seconds.', $seconds),
            );
        }
    }

    private function recordFailedAttempt(Request $request, string $email): void
    {
        $key = $this->throttleKey($request, $email);
        RateLimiter::hit($key, self::DECAY_SECONDS);

        $progressiveKey = $this->progressiveThrottleKey($email);
        RateLimiter::hit($progressiveKey, self::PROGRESSIVE_DECAY_SECONDS);

        // Log failure to security channel with hashed IP, strictly excluding password
        Log::channel('security')->warning('Failed login attempt', [
            'email' => $email,
            'ip_hash' => hash('sha256', (string) $request->ip() . (string) config('app.key')),
            'attempts' => RateLimiter::attempts($key),
            'progressive_attempts' => RateLimiter::attempts($progressiveKey),
        ]);
    }

    private function clearRateLimits(Request $request, string $email): void
    {
        RateLimiter::clear($this->throttleKey($request, $email));
        RateLimiter::clear($this->progressiveThrottleKey($email));
    }

    private function throttleKey(Request $request, string $email): string
    {
        return 'login|'.Str::transliterate($email.'|'.$request->ip());
    }

    private function progressiveThrottleKey(string $email): string
    {
        return 'login_lockout|'.Str::transliterate($email);
    }
}
