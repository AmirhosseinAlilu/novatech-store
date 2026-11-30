<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Orders;

use App\Http\Requests\Admin\Orders\IndexOrderRequest;
use App\Http\Resources\Admin\AdminOrderResource;
use App\Models\Orders\Order;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class IndexOrderController
{
    /**
     * GET /api/v1/admin/orders
     *
     * List orders with filters: status, date range, customer name/email/phone,
     * order number. Paginated, most recent first.
     */
    public function __invoke(IndexOrderRequest $request): AnonymousResourceCollection
    {
        $query = Order::query()->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->enum('status', \App\Enums\OrderStatus::class));
        }

        if ($request->filled('number')) {
            $query->where('number', 'like', '%' . $request->input('number') . '%');
        }

        if ($request->filled('customer')) {
            $customer = $request->input('customer');
            $query->where(function ($q) use ($customer) {
                $q->where('customer_name', 'like', '%' . $customer . '%')
                  ->orWhere('customer_email', 'like', '%' . $customer . '%')
                  ->orWhere('customer_phone', 'like', '%' . $customer . '%');
            });
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->input('date_to'));
        }

        $orders = $query->paginate($request->input('per_page', 20));

        return AdminOrderResource::collection($orders);
    }
}
