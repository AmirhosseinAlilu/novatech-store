<?php

namespace App\Console\Commands;

use App\Actions\Payments\ApplyGatewayVerificationAction;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Orders\Payment;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ReconcilePaymentsCommand extends Command
{
    protected $signature = 'payments:reconcile {--minutes=10 : Minimum age in minutes of pending payments to reconcile}';

    protected $description = 'Reconcile pending payments older than specified minutes against gateways';

    public function handle(
        PaymentGatewayManager $gateways,
        ApplyGatewayVerificationAction $applyVerification,
    ): int {
        $now = now();
        $minutes = max(1, (int) $this->option('minutes'));
        $cutoffTime = $now->copy()->subMinutes($minutes);
        $twentyFourHoursAgo = $now->copy()->subHours(24);

        $pendingPayments = Payment::query()
            ->where('status', PaymentStatus::Pending)
            ->whereNotNull('gateway_reference')
            ->where('created_at', '<=', $cutoffTime)
            ->where('created_at', '>=', $twentyFourHoursAgo)
            ->whereHas('order', function ($q) {
                $q->whereIn('status', [OrderStatus::AwaitingPayment, OrderStatus::Cancelled]);
            })
            ->with(['order', 'order.items'])
            ->get();

        if ($pendingPayments->isEmpty()) {
            $this->info('No pending payments requiring reconciliation.');
            return Command::SUCCESS;
        }

        $this->info("Found {$pendingPayments->count()} pending payment(s) to inspect.");

        $reconciled = 0;
        $refunds = 0;

        foreach ($pendingPayments as $payment) {
            try {
                if (! $gateways->available($payment->gateway)) {
                    continue;
                }

                $gateway = $gateways->for($payment->gateway);

                // Reconcile checks if bank processed payment despite missing customer callback
                $verification = $gateway->verify($payment, [
                    'Authority' => $payment->gateway_reference,
                    'Status' => 'OK',
                ]);

                if ($verification['status'] === 'successful') {
                    $result = DB::transaction(function () use ($payment, $applyVerification, $verification) {
                        $payment->refresh();
                        $order = $payment->order()->lockForUpdate()->first();

                        return $applyVerification->execute($payment, $order, $verification);
                    }, 3);

                    $reconciled++;
                    if ($result['requires_refund']) {
                        $refunds++;
                        Log::channel('shop')->critical("Payment {$payment->id} reconciled on expired order {$payment->order_id}; queued for refund");
                    }
                }
            } catch (\Throwable $e) {
                Log::channel('shop')->error("Reconciliation error on payment {$payment->id}: " . $e->getMessage());
            }
        }

        $this->info("Reconciliation complete. {$reconciled} settled, {$refunds} flagged for refund.");
        return Command::SUCCESS;
    }
}
