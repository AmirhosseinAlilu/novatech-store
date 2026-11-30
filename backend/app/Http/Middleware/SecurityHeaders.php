<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Attaches standard security headers across all HTTP responses, enforces
 * HTTPS redirects when configured, sets Cross-Origin policies, and delivers
 * Content Security Policy (CSP) headers.
 */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('security.force_https', false) && ! $request->isSecure()) {
            return redirect()->secure($request->getRequestUri(), 301);
        }

        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-XSS-Protection', '0');

        // CORP: same-site on /api/* only — static assets must not have this
        // restriction so CDNs and image caches operate unhindered.
        if ($request->is('api/*')) {
            $response->headers->set('Cross-Origin-Resource-Policy', 'same-site');
        } elseif ($request->is('storage/*')) {
            $response->headers->set('Cross-Origin-Resource-Policy', 'cross-origin');
            $response->headers->set('Access-Control-Allow-Origin', '*');
        }

        // Sensitive/authenticated endpoints must never be stored in intermediary caches.
        if ($request->user() !== null || $request->is('api/v1/admin/*') || $request->is('api/v1/auth/me')) {
            $response->headers->set('Cache-Control', 'no-store, private');
            $response->headers->set('Pragma', 'no-cache');
        }

        // HSTS: only emit on HTTPS connections when enabled.
        if (config('security.hsts.enabled', false) && $request->isSecure()) {
            $maxAge = (int) config('security.hsts.max_age', 31536000);
            $hsts = "max-age={$maxAge}";

            if (config('security.hsts.subdomains', false)) {
                $hsts .= '; includeSubDomains';
            }

            if (config('security.hsts.preload', false)) {
                $hsts .= '; preload';
            }

            $response->headers->set('Strict-Transport-Security', $hsts);
        }

        // CSP: deliver on HTML responses or web endpoints.
        $contentType = (string) $response->headers->get('Content-Type');
        $isHtml = str_contains($contentType, 'text/html') || ! $request->is('api/*');

        if ($isHtml) {
            $this->applyCsp($response);
        }

        return $response;
    }

    private function applyCsp(Response $response): void
    {
        $directives = config('security.csp.directives', []);
        $reportUri = config('security.csp.report_uri');

        $parts = [];
        foreach ($directives as $directive => $sources) {
            $parts[] = $directive.' '.implode(' ', (array) $sources);
        }

        if ($reportUri) {
            $parts[] = "report-uri {$reportUri}";
        }

        $policy = implode('; ', $parts);
        $headerName = config('security.csp.mode', 'report-only') === 'enforce'
            ? 'Content-Security-Policy'
            : 'Content-Security-Policy-Report-Only';

        $response->headers->set($headerName, $policy);
    }
}
