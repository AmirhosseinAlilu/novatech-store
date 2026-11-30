<?php

namespace App\Actions\Returns;

use App\Enums\ReturnStatus;
use App\Models\Returns\ReturnRequest;
use App\Models\Returns\ReturnStatusHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TransitionReturnStatusAction
{
    /**
     * Move a return request to a new status.
     *
     * @param  ReturnStatus  $to  Destination status
     * @param  string|null  $note  Reason or explanation
     * @param  string  $actorType  customer | admin | system
     * @param  int|null  $actorId  User ID of actor
     * @param  string|null  $rejectionReasonCode  Short rejection reason code (max 64 chars)
     *
     * @throws ValidationException
     */
    public function execute(
        ReturnRequest $returnRequest,
        ReturnStatus $to,
        ?string $note = null,
        string $actorType = 'system',
        ?int $actorId = null,
        ?string $rejectionReasonCode = null,
    ): ReturnRequest {
        $returnRequest = DB::transaction(function () use ($returnRequest, $to, $note, $actorType, $actorId, $rejectionReasonCode): ReturnRequest {
            $returnRequest->refresh();

            if (! $returnRequest->status->canTransitionTo($to)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot transition return status from '{$returnRequest->status->label()}' to '{$to->label()}'."],
                ]);
            }

            $from = $returnRequest->status;
            $returnRequest->status = $to;

            // Stamp appropriate timestamps
            $now = now();
            match ($to) {
                ReturnStatus::Requested => $returnRequest->requested_at = $now,
                ReturnStatus::Approved => $returnRequest->approved_at = $now,
                ReturnStatus::Received => $returnRequest->received_at = $now,
                ReturnStatus::RefundPending => $returnRequest->inspected_at = $now,
                ReturnStatus::Completed => $returnRequest->completed_at = $now,
                ReturnStatus::ClosedNoRefund, ReturnStatus::Rejected, ReturnStatus::Cancelled => $returnRequest->closed_at = $now,
                default => null,
            };

            if ($to === ReturnStatus::Cancelled && $note !== null) {
                $returnRequest->cancel_reason = $note;
            } elseif ($to === ReturnStatus::Rejected) {
                $code = $rejectionReasonCode ?? $note;
                if ($code !== null) {
                    $returnRequest->rejection_reason_code = Str::limit($code, 64, '');
                }
            }

            $returnRequest->save();

            ReturnStatusHistory::create([
                'return_request_id' => $returnRequest->id,
                'from_status' => $from,
                'to_status' => $to,
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'note' => $note,
                'created_at' => $now,
            ]);

            return $returnRequest;
        });

        return $returnRequest;
    }
}
