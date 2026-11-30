<?php

namespace App\Http\Controllers\Api\V1\Addresses;

use App\Http\Controllers\Controller;
use App\Http\Resources\AddressResource;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/addresses
 *
 * The caller's saved addresses — the checkout's address book.
 */
final class ListAddressesController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $addresses = $request->user()->addresses()
            ->with('province', 'city')
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();

        return ApiResponse::success(AddressResource::collection($addresses));
    }
}
