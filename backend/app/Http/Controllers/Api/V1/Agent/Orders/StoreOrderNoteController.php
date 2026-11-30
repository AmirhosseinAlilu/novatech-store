<?php

namespace App\Http\Controllers\Api\V1\Agent\Orders;

use App\Models\Integrations\ApiClient;
use App\Models\Orders\Order;
use App\Models\Orders\OrderNote;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use App\Support\Text\UserTextSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class StoreOrderNoteController
{
    /**
     * POST /api/v1/agent/orders/{order}/notes
     */
    public function __invoke(Request $request, Order $order): JsonResponse
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');

        $validated = $request->validate([
            'note' => ['required', 'string', 'min:1', 'max:1000'],
        ]);

        $sanitizedNote = UserTextSanitizer::clean($validated['note']);

        $note = DB::transaction(function () use ($order, $client, $sanitizedNote): OrderNote {
            $record = $order->notes()->create([
                'user_id' => null,
                'client_id' => $client?->id,
                'author_name' => $client ? 'agent:' . $client->name : 'agent:unknown',
                'note' => $sanitizedNote,
            ]);

            AuditLogger::record('order.agent_note', 'order', $order->id, null, [
                'client_id' => $client?->id,
                'client_name' => $client?->name,
                'note_id' => $record->id,
            ]);

            return $record;
        });

        return ApiResponse::created([
            'note' => [
                'id' => $note->id,
                'order_number' => $order->number,
                'author' => $note->author,
                'note' => $note->note,
                'created_at' => $note->created_at?->toIso8601ZuluString(),
            ],
        ]);
    }
}
