<?php

namespace App\Services\Seo;

use App\Models\SlugRedirect;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Manages 301 slug redirects, collapse chains, and loop prevention.
 *
 * Rules:
 * - Only internal paths are allowed (must begin with /).
 * - Multi-hop chains are flattened: if A -> B and B -> C, then A -> C.
 * - Loops (A -> B -> A) and self-redirects (A -> A) are strictly prevented.
 * - If a previously redirected path is revived as a live entity, its redirect is deleted.
 */
final class RedirectService
{
    /**
     * Record a redirect from old path to new path.
     */
    public function record(string $fromPath, string $toPath, int $statusCode = 301): ?SlugRedirect
    {
        $from = $this->normalizePath($fromPath);
        $to = $this->normalizePath($toPath);

        if ($from === $to || ! $this->isInternal($from) || ! $this->isInternal($to)) {
            return null;
        }

        return DB::transaction(function () use ($from, $to, $statusCode) {
            // 1. If 'to' was previously redirected elsewhere, remove old redirect so revived slug is reachable
            SlugRedirect::where('from_path', $to)->delete();

            // 2. Collapse chains: any redirect pointing to $from should now point directly to $to
            SlugRedirect::where('to_path', $from)->update(['to_path' => $to]);

            // 3. Remove any redirect where from_path = $from and to_path would cause a loop
            SlugRedirect::where('from_path', $to)->where('to_path', $from)->delete();

            // 4. Create or update this redirect
            return SlugRedirect::updateOrCreate(
                ['from_path' => $from],
                ['to_path' => $to, 'status_code' => $statusCode],
            );
        });
    }

    /**
     * Lookup redirect target for a given request path.
     *
     * @return array{to_path: string, status_code: int}|null
     */
    public function lookup(string $path): ?array
    {
        $normalized = $this->normalizePath($path);

        $redirect = SlugRedirect::where('from_path', $normalized)->first();
        if ($redirect) {
            return [
                'to_path' => $redirect->to_path,
                'status_code' => $redirect->status_code,
            ];
        }

        // Also check raw path if different
        if ($path !== $normalized) {
            $rawRedirect = SlugRedirect::where('from_path', $path)->first();
            if ($rawRedirect) {
                return [
                    'to_path' => $rawRedirect->to_path,
                    'status_code' => $rawRedirect->status_code,
                ];
            }
        }

        return null;
    }

    /**
     * Validate manual redirect input for admin management.
     *
     * @throws ValidationException
     */
    public function validateManualRedirect(string $fromPath, string $toPath, ?int $ignoreId = null): void
    {
        if (! $this->isInternal($fromPath)) {
            throw ValidationException::withMessages(['from_path' => ['Source path must be a valid internal path starting with /.']]);
        }

        if (! $this->isInternal($toPath)) {
            throw ValidationException::withMessages(['to_path' => ['Target path must be a valid internal path starting with /.']]);
        }

        $from = $this->normalizePath($fromPath);
        $to = $this->normalizePath($toPath);

        if ($from === $to) {
            throw ValidationException::withMessages(['to_path' => ['Target path cannot be the same as the source path.']]);
        }

        // Check duplicate
        $query = SlugRedirect::where('from_path', $from);
        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }
        if ($query->exists()) {
            throw ValidationException::withMessages(['from_path' => ['A redirect already exists for this source path.']]);
        }

        // Check loop: does $to redirect back to $from?
        $seen = [$from, $to];
        $curr = $to;
        while ($target = SlugRedirect::where('from_path', $curr)->value('to_path')) {
            if ($target === $from) {
                throw ValidationException::withMessages(['to_path' => ['This redirect target would create a redirect loop.']]);
            }
            if (in_array($target, $seen, true)) {
                break;
            }
            $seen[] = $target;
            $curr = $target;
        }
    }

    /**
     * Delete redirect when path becomes live again.
     */
    public function revive(string $path): void
    {
        $normalized = $this->normalizePath($path);
        SlugRedirect::where('from_path', $normalized)->delete();
        SlugRedirect::where('from_path', $path)->delete();
    }

    /**
     * Normalize path: trim whitespace, ensure leading slash, remove trailing slash except for root.
     */
    public function normalizePath(string $path): string
    {
        $path = trim($path);
        if ($path === '' || $path === '/') {
            return '/';
        }

        // Ensure leading slash
        if (! str_starts_with($path, '/')) {
            $path = '/' . $path;
        }

        // Remove trailing slash
        return rtrim($path, '/');
    }

    /**
     * Internal path guard (prevents open redirects).
     */
    public function isInternal(string $path): bool
    {
        return str_starts_with($path, '/') && ! str_starts_with($path, '//') && ! str_contains($path, '\\');
    }
}
