<?php

namespace App\Http\Controllers\Api\V1\Admin\Foundation;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Support\Admin\AdminPermissions;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/admin/me — the actor's admin identity card.
 *
 * The admin SPA builds its whole shell from this response: which nav items
 * to render, which routes to guard. `roles` are the staff bundles the actor
 * satisfies *exactly* (same permission set) — for admins that is always
 * `admin` via the role bypass; a support user whose pivot permissions match
 * a bundle also reports it.
 */
final class ShowAdminMeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $held = $user->hasRole(\App\Enums\UserRole::Admin)
            ? AdminPermissions::ALL
            : $user->permissions()->pluck('name')->all();
        sort($held);

        $roles = [];
        foreach (AdminPermissions::roles() as $slug => $bundle) {
            $bundlePerms = $bundle['permissions'];
            sort($bundlePerms);
            if ($bundlePerms === $held) {
                $roles[] = $slug;
            }
        }

        return ApiResponse::success([
            'user' => (new UserResource($user))->toArray($request),
            'permissions' => $held,
            'roles' => $roles,
        ]);
    }
}
