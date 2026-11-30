<?php

namespace App\Services\Returns;

use App\Enums\OrderStatus;
use App\Enums\ReturnStatus;
use App\Models\Orders\Order;
use App\Models\User;

final class CustomerReturnRateCalculator
{
    /**
     * @return array<string, mixed>
     */
    public function calculate(User $customer): array
    {
        $totalOrdersCount = Order::query()
            ->where('user_id', $customer->id)
            ->where('status', '!=', OrderStatus::Cancelled)
            ->count();

        $returnedOrdersCount = Order::query()
            ->where('user_id', $customer->id)
            ->whereHas('returns', function ($q): void {
                $q->whereIn('status', [
                    ReturnStatus::Approved,
                    ReturnStatus::Received,
                    ReturnStatus::RefundPending,
                    ReturnStatus::Completed,
                ]);
            })
            ->count();

        $rate = $totalOrdersCount > 0 ? round(($returnedOrdersCount / $totalOrdersCount) * 100, 1) : 0.0;
        $isHigh = $totalOrdersCount >= 3 && ($returnedOrdersCount / $totalOrdersCount) >= 0.20;

        return [
            'total_orders_count' => $totalOrdersCount,
            'returned_orders_count' => $returnedOrdersCount,
            'return_rate_percentage' => $rate,
            'is_high_return_rate' => $isHigh,
        ];
    }
}
