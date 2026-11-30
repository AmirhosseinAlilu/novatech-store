<?php

namespace App\Http\Controllers\Api\V1\Admin\Seo;

use App\Http\Controllers\Controller;
use App\Models\SlugRedirect;
use App\Services\AuditLogger;
use App\Services\Seo\RedirectService;
use App\Support\ApiResponse;
use App\Support\CacheVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AdminRedirectController extends Controller
{
    public function __construct(
        private readonly RedirectService $redirectService
    ) {}

    /**
     * GET /api/v1/admin/seo/redirects
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = min(100, max(1, (int) $request->input('per_page', 20)));
        $search = trim((string) $request->input('q', ''));

        $query = SlugRedirect::query()->latest();

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('from_path', 'like', "%{$search}%")
                    ->orWhere('to_path', 'like', "%{$search}%");
            });
        }

        $redirects = $query->paginate($perPage);

        return ApiResponse::success(
            $redirects->items(),
            ApiResponse::paginationMeta($redirects)
        );
    }

    /**
     * POST /api/v1/admin/seo/redirects
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'from_path' => ['required', 'string', 'max:1000'],
            'to_path' => ['required', 'string', 'max:1000'],
            'status_code' => ['sometimes', 'integer', 'in:301,302'],
        ]);

        $statusCode = (int) ($validated['status_code'] ?? 301);

        // Validation against loops, open redirects, duplicates
        $this->redirectService->validateManualRedirect($validated['from_path'], $validated['to_path']);

        $redirect = $this->redirectService->record(
            $validated['from_path'],
            $validated['to_path'],
            $statusCode
        );

        AuditLogger::record('seo.redirect_created', 'slug_redirects', $redirect->id, $user->id, [
            'from_path' => $redirect->from_path,
            'to_path' => $redirect->to_path,
            'status_code' => $redirect->status_code,
        ]);

        CacheVersion::bump('content');

        return ApiResponse::created($redirect);
    }

    /**
     * DELETE /api/v1/admin/seo/redirects/{id}
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $redirect = SlugRedirect::findOrFail($id);

        $from = $redirect->from_path;
        $to = $redirect->to_path;

        $redirect->delete();

        AuditLogger::record('seo.redirect_deleted', 'slug_redirects', $id, $user->id, [
            'from_path' => $from,
            'to_path' => $to,
        ]);

        CacheVersion::bump('content');

        return ApiResponse::success(['deleted' => true]);
    }
}
