<?php

namespace App\Http\Controllers\Api\V1\Admin\Foundation;

use App\Http\Controllers\Controller;
use App\Support\Admin\AdminPermissions;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/admin/roles — the staff role bundles with per-actor assignability.
 *
 * `assignable` is the escalation guard from M5 in data form: an actor may
 * grant a bundle only if they hold EVERY permission inside it (admins, who
 * pass every check, can assign anything). The frontend renders the rest
 * disabled with the reason — it never decides by itself.
 */
final class ListRolesController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $roles = [];
        foreach (AdminPermissions::roles() as $slug => $bundle) {
            $assignable = true;
            foreach ($bundle['permissions'] as $permission) {
                if (! $user->hasPermission($permission)) {
                    $assignable = false;
                    break;
                }
            }

            $roles[] = [
                'slug' => $slug,
                'label' => $bundle['label'],
                'permissions' => $bundle['permissions'],
                'assignable' => $assignable,
                'is_role' => $bundle['pseudo'] ?? false,
            ];
        }

        return ApiResponse::success($roles);
    }
}
