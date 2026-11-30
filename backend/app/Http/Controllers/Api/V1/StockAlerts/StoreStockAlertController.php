<?php

namespace App\Http\Controllers\Api\V1\StockAlerts;

use App\Http\Controllers\Controller;
use App\Http\Requests\StockAlerts\StoreStockAlertRequest;
use App\Models\Messaging\StockAlert;
use App\Services\Messaging\PhoneNumber;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class StoreStockAlertController extends Controller
{
    public function __invoke(StoreStockAlertRequest $request): JsonResponse
    {
        $user = $request->user('sanctum') ?? $request->user();
        $productId = (int) $request->input('product_id');
        $variantId = $request->filled('variant_id') ? (int) $request->input('variant_id') : null;

        $rawPhone = $request->input('phone');
        if (empty($rawPhone) && $user && isset($user->verified_phone)) {
            $rawPhone = $user->verified_phone;
        }

        $phone = PhoneNumber::parse((string) $rawPhone);
        if (! $phone) {
            return ApiResponse::error('INVALID_PHONE', 'Please enter a valid phone number.', 422, 'phone');
        }

        $secret = (string) config('messaging.hash_key', config('app.key'));
        $phoneHash = $phone->hash($secret);
        $phoneMasked = $phone->masked();

        // Limit check: max 20 pending alerts per phone
        $pendingCount = StockAlert::query()
            ->where('phone_hash', $phoneHash)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->count();

        if ($pendingCount >= 20) {
            return ApiResponse::error(
                'LIMIT_EXCEEDED',
                'You have reached the maximum number of active stock alerts (20).',
                422
            );
        }

        // Idempotency: if already subscribed to this product/variant, return existing
        $existing = StockAlert::query()
            ->where('phone_hash', $phoneHash)
            ->where('product_id', $productId)
            ->where('variant_id', $variantId)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->first();

        if ($existing) {
            return ApiResponse::success([
                'id' => $existing->id,
                'product_id' => $existing->product_id,
                'variant_id' => $existing->variant_id,
                'phone_masked' => $existing->phone_masked,
                'status' => $existing->status,
                'expires_at' => $existing->expires_at->toIso8601String(),
            ], ['message' => 'A stock alert is already active for this item.']);
        }

        $alert = StockAlert::create([
            'user_id' => $user?->id,
            'product_id' => $productId,
            'variant_id' => $variantId,
            'phone_hash' => $phoneHash,
            'phone_masked' => $phoneMasked,
            'phone' => $phone->national(),
            'status' => 'pending',
            'expires_at' => now()->addDays(90),
        ]);

        return ApiResponse::created([
            'id' => $alert->id,
            'product_id' => $alert->product_id,
            'variant_id' => $alert->variant_id,
            'phone_masked' => $alert->phone_masked,
            'status' => $alert->status,
            'expires_at' => $alert->expires_at->toIso8601String(),
        ], ['message' => 'Stock alert subscribed successfully.']);
    }
}
