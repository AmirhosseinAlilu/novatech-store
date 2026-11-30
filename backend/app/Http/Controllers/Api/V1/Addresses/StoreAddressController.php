<?php

namespace App\Http\Controllers\Api\V1\Addresses;

use App\Http\Controllers\Controller;
use App\Http\Requests\Addresses\StoreAddressRequest;
use App\Http\Resources\AddressResource;
use App\Models\Address;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

final class StoreAddressController extends Controller
{
    public function __invoke(StoreAddressRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        if ($user->addresses()->count() >= (int) config('shop.addresses.max_per_user', 10)) {
            return ApiResponse::error('address_limit', 'Maximum number of saved addresses reached.', 422);
        }

        return DB::transaction(function () use ($user, $data): JsonResponse {
            if (! empty($data['is_default'])) {
                $user->addresses()->update(['is_default' => false]);
            }

            $address = $user->addresses()->create($data);

            return ApiResponse::created(new AddressResource($address->load('province', 'city')));
        });
    }
}
