<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Orders;

use App\Http\Requests\Admin\Orders\StoreOrderNoteRequest;
use App\Models\Orders\Order;
use App\Models\Orders\OrderNote;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

final class StoreOrderNoteController
{
    /**
     * POST /api/v1/admin/orders/{order}/notes
     *
     * Add an internal note to the order — what the fulfilment team writes in
     * the margin so the next person who opens the order knows what happened off
     * the state machine.
     */
    public function __invoke(StoreOrderNoteRequest $request, Order $order): JsonResponse
    {
        $note = DB::transaction(function () use ($request, $order): OrderNote {
            return $order->notes()->create([
                'user_id' => $request->user()->id,
                'note' => $request->input('note'),
            ]);
        });

        return ApiResponse::success(
            ['note' => [
                'id' => $note->id,
                'user_name' => $request->user()->name,
                'note' => $note->note,
                'created_at' => $note->created_at->toIso8601String(),
            ]],
            __('Note saved.'),
            201,
        );
    }
}
