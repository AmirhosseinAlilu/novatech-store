<?php

namespace App\Http\Controllers\Api\V1\Addresses;

use App\Http\Controllers\Controller;
use App\Http\Requests\Addresses\UpdateAddressRequest;
use App\Http\Resources\AddressResource;
use App\Models\Address;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * PATCH /api/v1/addresses/{address}
 *
 * Update a saved address. `is_default` moves atomically — a user cannot end
 * up with two defaults because the swap happens in a transaction.
 */
final class UpdateAddressController extends Controller
{
    public function __invoke(UpdateAddressRequest $request, Address $address): JsonResponse
    {
        if ($address->user_id !== $request->user()->id) {
            abort(404);
        }

        $data = $request->validated();

        return DB::transaction(function () use ($request, $address, $data): JsonResponse {
            if (! empty($data['is_default'])) {
                $request->user()->addresses()->where('id', '!=', $address->id)->update(['is_default' => false]);
            }

            $address->update($data);

            return ApiResponse::success(new AddressResource($address->fresh()->load('province', 'city')));
        });
    }
}
