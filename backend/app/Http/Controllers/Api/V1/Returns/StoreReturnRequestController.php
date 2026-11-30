<?php

namespace App\Http\Controllers\Api\V1\Returns;

use App\Enums\ReturnCondition;
use App\Enums\ReturnReason;
use App\Enums\ReturnStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Returns\StoreReturnRequestRequest;
use App\Http\Resources\Returns\ReturnRequestResource;
use App\Models\Orders\Order;
use App\Models\Orders\OrderItem;
use App\Models\Returns\ReturnItem;
use App\Models\Returns\ReturnRequest;
use App\Models\Returns\ReturnStatusHistory;
use App\Services\Returns\ReturnEligibilityService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class StoreReturnRequestController extends Controller
{
    public function __invoke(
        StoreReturnRequestRequest $request,
        ReturnEligibilityService $eligibilityService
    ): JsonResponse {
        $user = $request->user();
        $idempotencyKey = $request->header('Idempotency-Key');

        if (! empty($idempotencyKey)) {
            $existing = ReturnRequest::where('user_id', $user->id)
                ->where('idempotency_key', $idempotencyKey)
                ->with(['items.orderItem.product', 'images', 'order'])
                ->first();

            if ($existing !== null) {
                return (new ReturnRequestResource($existing))
                    ->response()
                    ->setStatusCode(200);
            }
        }

        $order = Order::where('number', $request->input('order_number'))->firstOrFail();

        if ($order->user_id !== $user->id) {
            abort(403, 'You do not have permission to access this order.');
        }

        $eligibility = $eligibilityService->checkOrderEligibility($order);
        if (! $eligibility['is_eligible']) {
            throw ValidationException::withMessages([
                'order_number' => [$eligibility['blocker']['message'] ?? 'This order is not eligible for return.'],
            ]);
        }

        $itemsInput = $request->input('items', []);
        $itemsByOrderItemId = collect($eligibility['items'])->keyBy('order_item_id');

        $errors = [];
        foreach ($itemsInput as $index => $itemData) {
            $orderItemId = $itemData['order_item_id'];
            $reqQty = (int) $itemData['quantity'];

            $eligibleItem = $itemsByOrderItemId->get($orderItemId);
            if (! $eligibleItem || ! $eligibleItem['is_returnable']) {
                $msg = $eligibleItem['blocker']['message'] ?? 'This item is not eligible for return.';
                $errors["items.{$index}.order_item_id"] = [$msg];
                continue;
            }

            if ($reqQty > $eligibleItem['available_quantity']) {
                $errors["items.{$index}.quantity"] = [
                    "Requested quantity ({$reqQty}) exceeds the returnable quantity ({$eligibleItem['available_quantity']}).",
                ];
            }
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        $returnRequest = DB::transaction(function () use ($user, $order, $itemsInput, $request, $idempotencyKey): ReturnRequest {
            $return = ReturnRequest::create([
                'number' => ReturnRequest::generateNumber(),
                'order_id' => $order->id,
                'user_id' => $user->id,
                'status' => ReturnStatus::Draft,
                'customer_note' => $request->input('customer_note'),
                'idempotency_key' => $idempotencyKey,
            ]);

            foreach ($itemsInput as $itemData) {
                ReturnItem::create([
                    'return_request_id' => $return->id,
                    'order_item_id' => $itemData['order_item_id'],
                    'quantity' => (int) $itemData['quantity'],
                    'reason_code' => ReturnReason::from($itemData['reason']),
                    'condition' => ReturnCondition::from($itemData['condition']),
                    'note' => $itemData['customer_comment'] ?? null,
                ]);
            }

            ReturnStatusHistory::create([
                'return_request_id' => $return->id,
                'from_status' => null,
                'to_status' => ReturnStatus::Draft->value,
                'actor_type' => 'customer',
                'actor_id' => $user->id,
                'note' => 'Return request draft created',
                'created_at' => now(),
            ]);

            return $return;
        });

        $returnRequest->load(['items.orderItem.product', 'images', 'order']);

        return (new ReturnRequestResource($returnRequest))
            ->response()
            ->setStatusCode(201);
    }
}
