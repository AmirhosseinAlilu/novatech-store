<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Guards the endpoints that start a session.
 *
 * Sanctum only applies the session and CSRF middleware when the request carries
 * an Origin (or Referer) matching SANCTUM_STATEFUL_DOMAINS. A request without
 * one therefore reaches the controller with no session at all, and touching
 * `$request->session()` would blow up as an opaque 500.
 *
 * Phase 3 issues no API tokens for the web app, so cookie auth is the only way
 * in and refusing the request outright is the honest answer.
 */
final class RequireStatefulSession
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            throw new HttpException(
                Response::HTTP_BAD_REQUEST,
                'This endpoint authenticates with a session cookie. Send the request from an origin '
                .'listed in SANCTUM_STATEFUL_DOMAINS and see docs/api/overview.md for the CSRF handshake.',
            );
        }

        return $next($request);
    }
}
