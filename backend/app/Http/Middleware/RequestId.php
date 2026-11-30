<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Assigns a unique tracking identifier (UUID) to every incoming request.
 *
 * If the client supplies a valid UUID in the `X-Request-Id` header, it is
 * preserved (e.g. from an API gateway or upstream proxy); otherwise a new
 * UUIDv4 is generated. The ID is bound to the logging context and attached
 * to the outgoing response header so clients and logs share the same trace token.
 */
final class RequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $incomingId = $request->header('X-Request-Id');

        $requestId = ($incomingId && Str::isUuid($incomingId))
            ? $incomingId
            : Str::uuid()->toString();

        $request->attributes->set('request_id', $requestId);
        Log::withContext(['request_id' => $requestId]);

        $response = $next($request);

        $response->headers->set('X-Request-Id', $requestId);

        return $response;
    }
}
