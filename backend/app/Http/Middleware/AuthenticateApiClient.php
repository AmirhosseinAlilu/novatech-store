<?php

namespace App\Http\Middleware;

use App\Models\Integrations\ApiClient;
use App\Services\Integrations\ApiClientService;
use App\Services\Settings\SettingService;
use App\Support\ApiResponse;
use App\Support\Security\CidrMatcher;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateApiClient
{
    public function handle(Request $request, Closure $next): Response
    {
        // 1. Global kill switch check
        if (! SettingService::isIntegrationsEnabled()) {
            return ApiResponse::error(
                'INTEGRATIONS_DISABLED',
                'External automation and AI agent integrations are currently disabled.',
                Response::HTTP_SERVICE_UNAVAILABLE
            );
        }

        // 2. Authenticate API client with timing equalization
        $authResult = ApiClientService::authenticate($request);
        $client = $authResult['client'];
        $status = $authResult['status'];

        if (! $client) {
            return match ($status) {
                'client_locked' => ApiResponse::error('CLIENT_LOCKED', 'API client is temporarily locked due to repeated authentication failures.', Response::HTTP_UNAUTHORIZED),
                'client_inactive' => ApiResponse::error('CLIENT_INACTIVE', 'API client has been deactivated.', Response::HTTP_UNAUTHORIZED),
                'client_expired' => ApiResponse::error('CLIENT_EXPIRED', 'API client credentials have expired.', Response::HTTP_UNAUTHORIZED),
                default => ApiResponse::error('UNAUTHENTICATED', 'Invalid or missing API client credentials.', Response::HTTP_UNAUTHORIZED),
            };
        }

        // 3. IP allowlist validation
        if (! empty($client->ip_allowlist)) {
            $clientIp = $request->ip() ?? '127.0.0.1';
            if (! CidrMatcher::match($clientIp, $client->ip_allowlist)) {
                return ApiResponse::error('IP_NOT_ALLOWED', 'Client IP is not permitted.', Response::HTTP_FORBIDDEN);
            }
        }

        // 4. Rate limiting per client (60 requests per minute default)
        $rateLimitKey = "api_client_rate:{$client->id}";
        if (RateLimiter::tooManyAttempts($rateLimitKey, 60)) {
            $seconds = RateLimiter::availableIn($rateLimitKey);
            $response = ApiResponse::error('RATE_LIMIT_EXCEEDED', 'Client rate limit exceeded.', Response::HTTP_TOO_MANY_REQUESTS);
            $response->headers->set('Retry-After', (string) $seconds);
            return $response;
        }
        RateLimiter::hit($rateLimitKey, 60);

        // 5. Update last used timestamp (throttled)
        ApiClientService::touchLastUsed($client, $request);

        // 6. Bind client to request attributes
        $request->attributes->set('api_client', $client);

        $response = $next($request);

        // 7. Record immutable audit entry
        ApiClientService::recordAudit($client, $request, $response->getStatusCode());

        return $response;
    }
}
