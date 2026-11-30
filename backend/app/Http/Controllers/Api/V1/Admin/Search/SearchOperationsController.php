<?php

namespace App\Http\Controllers\Api\V1\Admin\Search;

use App\Http\Controllers\Controller;
use App\Models\Search\SearchRun;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

final class SearchOperationsController extends Controller
{
    public function reindex(Request $request): JsonResponse
    {
        $exitCode = Artisan::call('search:reindex', ['--swap' => true]);
        $latestRun = SearchRun::query()->where('type', 'reindex')->latest('id')->first();

        return ApiResponse::success([
            'exit_code' => $exitCode,
            'run' => $latestRun,
            'message' => $exitCode === 0 ? 'Search reindex completed successfully.' : 'Failed to run search reindex.',
        ]);
    }

    public function verify(Request $request): JsonResponse
    {
        $repair = $request->boolean('repair', false);
        $exitCode = Artisan::call('search:verify', ['--repair' => $repair]);
        $latestRun = SearchRun::query()->whereIn('type', ['verify', 'repair'])->latest('id')->first();

        return ApiResponse::success([
            'exit_code' => $exitCode,
            'run' => $latestRun,
            'message' => 'Index sync verification completed successfully.',
        ]);
    }

    public function runs(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->query('per_page', 15), 50));
        $paginator = SearchRun::query()->latest('id')->paginate($perPage);

        return ApiResponse::success(
            $paginator->items(),
            ApiResponse::paginationMeta($paginator)
        );
    }
}
