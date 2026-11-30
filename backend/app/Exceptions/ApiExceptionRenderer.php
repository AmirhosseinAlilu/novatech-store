<?php

namespace App\Exceptions;

use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Turns any exception raised on an API request into the Shop error envelope.
 *
 * Registered from bootstrap/app.php via $exceptions->render(...). Returning
 * null lets Laravel render the response itself, so web (HTML) behaviour is
 * untouched.
 *
 * Contract: docs/api/overview.md — the `code` values are the stable part the
 * SPA switches on. Messages are developer-facing English; the SPA owns the
 * Persian wording.
 */
final class ApiExceptionRenderer
{
    /**
     * @return Response|null null when this request is not an API request
     */
    public function __invoke(Throwable $e, Request $request): ?Response
    {
        if (! $this->handles($request)) {
            return null;
        }

        return $this->toEnvelope($e, $request);
    }

    private function handles(Request $request): bool
    {
        return $request->is('api/*') || $request->expectsJson();
    }

    private function toEnvelope(Throwable $e, Request $request): Response
    {
        return match (true) {
            $e instanceof ValidationException => ApiResponse::errors(
                $this->validationErrors($e),
                Response::HTTP_UNPROCESSABLE_ENTITY,
            ),
            $e instanceof AuthenticationException => ApiResponse::error(
                'UNAUTHENTICATED',
                'Authentication is required.',
                Response::HTTP_UNAUTHORIZED,
            ),
            $e instanceof AuthorizationException,
            $e instanceof AccessDeniedHttpException => ApiResponse::error(
                'FORBIDDEN',
                'You are not allowed to perform this action.',
                Response::HTTP_FORBIDDEN,
            ),
            $e instanceof ModelNotFoundException,
            $e instanceof NotFoundHttpException => ApiResponse::error(
                'NOT_FOUND',
                'The requested resource was not found.',
                Response::HTTP_NOT_FOUND,
            ),
            $e instanceof MethodNotAllowedHttpException => ApiResponse::error(
                'METHOD_NOT_ALLOWED',
                'This HTTP method is not supported for this endpoint.',
                Response::HTTP_METHOD_NOT_ALLOWED,
            ),
            $e instanceof HttpExceptionInterface => $this->fromHttpException($e),
            default => $this->unexpected($e, $request),
        };
    }

    /**
     * @return list<array{code: string, message: string, field: string|null}>
     */
    private function validationErrors(ValidationException $e): array
    {
        $errors = [];

        foreach ($e->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $errors[] = ApiResponse::errorItem('VALIDATION_ERROR', $message, (string) $field);
            }
        }

        if ($errors === []) {
            $errors[] = ApiResponse::errorItem(
                'VALIDATION_ERROR',
                $e->getMessage() !== '' ? $e->getMessage() : 'The given data was invalid.',
            );
        }

        return $errors;
    }

    private function fromHttpException(HttpExceptionInterface $e): Response
    {
        $status = $e->getStatusCode();

        $response = ApiResponse::error(
            $this->codeForStatus($status),
            $e->getMessage() !== '' ? $e->getMessage() : $this->reasonPhrase($status),
            $status,
        );

        // Carry the headers the exception came with — Retry-After on a 429,
        // Allow on a 405. The envelope is the body contract; these are the ones
        // an HTTP client is entitled to read without parsing it.
        $response->headers->add($e->getHeaders());

        return $response;
    }

    private function unexpected(Throwable $e, Request $request): Response
    {
        $item = ApiResponse::errorItem('SERVER_ERROR', 'An unexpected error occurred.');

        // Local debugging aid only. Never emitted when APP_DEBUG is false, so
        // production responses stay free of paths, SQL, and internals.
        if (config('app.debug')) {
            $item['debug'] = [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ];
        }

        $requestId = $request->attributes->get('request_id') ?? $request->header('X-Request-Id');
        $meta = $requestId ? ['request_id' => $requestId] : [];

        $response = ApiResponse::errors([$item], Response::HTTP_INTERNAL_SERVER_ERROR, $meta);

        if ($requestId) {
            $response->headers->set('X-Request-Id', $requestId);
        }

        return $response;
    }

    private function codeForStatus(int $status): string
    {
        return match ($status) {
            Response::HTTP_BAD_REQUEST => 'BAD_REQUEST',
            Response::HTTP_UNAUTHORIZED => 'UNAUTHENTICATED',
            Response::HTTP_FORBIDDEN => 'FORBIDDEN',
            Response::HTTP_NOT_FOUND => 'NOT_FOUND',
            Response::HTTP_METHOD_NOT_ALLOWED => 'METHOD_NOT_ALLOWED',
            Response::HTTP_CONFLICT => 'CONFLICT',
            Response::HTTP_UNPROCESSABLE_ENTITY => 'VALIDATION_ERROR',
            Response::HTTP_TOO_MANY_REQUESTS => 'TOO_MANY_REQUESTS',
            Response::HTTP_SERVICE_UNAVAILABLE => 'SERVICE_UNAVAILABLE',
            Response::HTTP_INTERNAL_SERVER_ERROR => 'SERVER_ERROR',
            default => 'HTTP_ERROR',
        };
    }

    private function reasonPhrase(int $status): string
    {
        return Response::$statusTexts[$status] ?? 'Request failed.';
    }
}
