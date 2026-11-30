<?php

namespace App\Http\Middleware;

use App\Models\Integrations\ApiClient;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireApiClientScope
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        /** @var ApiClient|null $client */
        $client = $request->attributes->get('api_client');

        if (! $client instanceof ApiClient) {
            return ApiResponse::error(
                'UNAUTHENTICATED',
                'API client context is missing.',
                Response::HTTP_UNAUTHORIZED
            );
        }

        if (! $client->hasScope($scope)) {
            return ApiResponse::error(
                'INSUFFICIENT_SCOPE',
                "Client lacks the required scope '{$scope}'.",
                Response::HTTP_FORBIDDEN
            );
        }

        return $next($request);
    }
}
