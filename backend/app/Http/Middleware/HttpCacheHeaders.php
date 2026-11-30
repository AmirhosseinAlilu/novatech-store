<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Attaches ETag and public Cache-Control headers to cacheable public read responses
 * and returns 304 Not Modified when the client provides a matching If-None-Match header.
 */
final class HttpCacheHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Only cache safe methods (GET, HEAD)
        if (! $request->isMethodSafe()) {
            return $response;
        }

        // Only cache successful 200 responses
        if ($response->getStatusCode() !== 200) {
            return $response;
        }

        // Never cache authenticated user responses or private admin routes
        if ($request->user() !== null || $request->is('api/v1/admin/*') || $request->is('api/v1/auth/me')) {
            return $response;
        }

        // Respect explicitly requested no-store
        if ($response->headers->hasCacheControlDirective('no-store')) {
            return $response;
        }

        $content = $response->getContent();
        if ($content === false || $content === '') {
            return $response;
        }

        $etag = '"' . sha1($content) . '"';
        $response->headers->set('ETag', $etag);

        // Apply public caching headers if not already customized
        if (! $response->headers->has('Cache-Control') || $response->headers->get('Cache-Control') === 'no-cache, private') {
            $response->headers->set('Cache-Control', 'public, max-age=60, stale-while-revalidate=300');
        }

        // Check conditional request
        $ifNoneMatch = $request->headers->get('If-None-Match');
        if ($ifNoneMatch !== null) {
            $clientEtag = trim($ifNoneMatch);
            $rawClientEtag = trim($clientEtag, 'W/');
            $rawServerEtag = trim($etag, 'W/');

            if ($clientEtag === '*' || $clientEtag === $etag || $rawClientEtag === $rawServerEtag || trim($rawClientEtag, '"') === trim($rawServerEtag, '"')) {
                $response->setNotModified();
            }
        }

        return $response;
    }
}
