<?php

namespace App\Console\Commands;

use App\Actions\Returns\TransitionReturnStatusAction;
use App\Enums\ReturnStatus;
use App\Models\Returns\ReturnRequest;
use Illuminate\Console\Command;

final class ExpireStaleReturnsCommand extends Command
{
    protected $signature = 'returns:expire-stale {--days=14 : Days allowed for customer shipment}';

    protected $description = 'Expire approved return requests that customer did not ship in time';

    public function handle(TransitionReturnStatusAction $transitionAction): int
    {
        $days = (int) $this->option('days');
        $threshold = now()->subDays($days);

        $staleReturns = ReturnRequest::where('status', ReturnStatus::Approved)
            ->whereNull('customer_shipped_at')
            ->where(function ($q) use ($threshold) {
                $q->where('approved_at', '<', $threshold)
                    ->orWhere(function ($sub) use ($threshold) {
                        $sub->whereNull('approved_at')
                            ->where('created_at', '<', $threshold);
                    });
            })
            ->get();

        $count = 0;
        foreach ($staleReturns as $returnRequest) {
            $transitionAction->execute(
                returnRequest: $returnRequest,
                to: ReturnStatus::Cancelled,
                actorType: 'system',
                actorId: null,
                note: "Customer return shipment window expired ({$days} days)"
            );

            $returnRequest->update([
                'cancel_reason' => "Customer return shipment window expired ({$days} days)",
            ]);

            $count++;
        }

        $this->info("Expired {$count} stale approved return request(s).");

        return self::SUCCESS;
    }
}
