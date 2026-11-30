<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ListUsersController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $query = User::query()->latest();

        if ($request->filled('search')) {
            $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim((string) $request->input('search')));
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('verified_phone', 'like', "%{$search}%");
            });
        }

        if ($request->filled('role')) {
            $roleVal = (string) $request->input('role');
            $role = UserRole::tryFrom($roleVal);
            if ($role) {
                $query->where('role', $role);
            }
        }

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        return ApiResponse::success(
            UserResource::collection($paginator->items()),
            ApiResponse::paginationMeta($paginator)
        );
    }
}
