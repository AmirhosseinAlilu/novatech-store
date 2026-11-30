<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

/**
 * The single source of truth for the Shop API response envelope.
 *
 * Every JSON endpoint under /api/v1 returns exactly this shape:
 *
 *   success: { "success": true,  "data": …, "meta": {}, "errors": [] }
 *   error:   { "success": false, "data": null, "meta": {}, "errors": [ … ] }
 *
 * Controllers must not hand-build response arrays. See docs/api/overview.md
 * and ADR-007.
 */
final class ApiResponse
{
    /**
     * A successful response carrying a payload.
     *
     * @param  array<string, mixed>  $meta
     */
    public static function success(mixed $data = null, array $meta = [], int $status = JsonResponse::HTTP_OK): JsonResponse
    {
        return self::make(true, $data, $meta, [], $status);
    }

    /**
     * A successful creation response (201).
     *
     * @param  array<string, mixed>  $meta
     */
    public static function created(mixed $data = null, array $meta = []): JsonResponse
    {
        return self::make(true, $data, $meta, [], JsonResponse::HTTP_CREATED);
    }

    /**
     * A failure response carrying a single error.
     *
     * @param  array<string, mixed>  $meta
     */
    public static function error(
        string $code,
        string $message,
        int $status,
        ?string $field = null,
        array $meta = [],
    ): JsonResponse {
        return self::errors([self::errorItem($code, $message, $field)], $status, $meta);
    }

    /**
     * A failure response carrying one or more errors.
     *
     * @param  list<array{code: string, message: string, field?: string|null}>  $errors
     * @param  array<string, mixed>  $meta
     */
    public static function errors(array $errors, int $status, array $meta = []): JsonResponse
    {
        return self::make(false, null, $meta, array_values($errors), $status);
    }

    /**
     * Build one entry of the `errors` array.
     *
     * @return array{code: string, message: string, field: string|null}
     */
    public static function errorItem(string $code, string $message, ?string $field = null): array
    {
        return [
            'code' => $code,
            'message' => $message,
            'field' => $field,
        ];
    }

    /**
     * The `meta` block that accompanies a paginated collection.
     *
     * This lives here, next to the envelope it fills, so that two list
     * endpoints cannot invent two different shapes for the same idea. The four
     * keys are the ones a client needs to render a pager and nothing else — the
     * page's own URLs are already known from the request that asked for them.
     *
     * @return array{current_page: int, per_page: int, total: int, last_page: int}
     */
    public static function paginationMeta(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ];
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  list<array<string, mixed>>  $errors
     */
    private static function make(bool $success, mixed $data, array $meta, array $errors, int $status): JsonResponse
    {
        return new JsonResponse([
            'success' => $success,
            'data' => $data,
            'meta' => (object) $meta,
            'errors' => $errors,
        ], $status);
    }
}
