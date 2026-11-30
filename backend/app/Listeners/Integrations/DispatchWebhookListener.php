<?php

namespace App\Listeners\Integrations;

use App\Events\OrderCancelled;
use App\Events\OrderDelivered;
use App\Events\OrderPaid;
use App\Events\OrderPlaced;
use App\Events\OrderShipped;
use App\Events\PaymentFailed;
use App\Events\QuestionAnswered;
use App\Events\ReviewApproved;
use App\Logging\LogRedactor;
use App\Models\Orders\Order;
use App\Models\Question;
use App\Models\Review;
use App\Services\Alerts\AlertNotifier;
use App\Services\Integrations\WebhookDispatcher;
use App\Services\Integrations\WebhookEventMapper;
use Illuminate\Support\Facades\Log;
use Throwable;

final class DispatchWebhookListener
{
    public function onOrderPlaced(OrderPlaced $event): void
    {
        $this->safeDispatch(function () use ($event) {
            $order = Order::find($event->orderId);
            if (! $order) return;
            $data = WebhookEventMapper::mapOrder($order);
            WebhookDispatcher::dispatch('order.placed', $data);
        }, 'order.placed');
    }

    public function onOrderPaid(OrderPaid $event): void
    {
        $this->safeDispatch(function () use ($event) {
            $order = Order::find($event->orderId);
            if (! $order) return;
            $data = WebhookEventMapper::mapOrder($order);
            WebhookDispatcher::dispatch('order.paid', $data);
        }, 'order.paid');
    }

    public function onOrderCancelled(OrderCancelled $event): void
    {
        $this->safeDispatch(function () use ($event) {
            $order = Order::find($event->orderId);
            if (! $order) return;
            $data = WebhookEventMapper::mapOrder($order);
            WebhookDispatcher::dispatch('order.cancelled', $data);
        }, 'order.cancelled');
    }

    public function onOrderShipped(OrderShipped $event): void
    {
        $this->safeDispatch(function () use ($event) {
            $order = Order::find($event->orderId);
            if (! $order) return;
            $data = WebhookEventMapper::mapOrder($order);
            WebhookDispatcher::dispatch('order.shipped', $data);
        }, 'order.shipped');
    }

    public function onOrderDelivered(OrderDelivered $event): void
    {
        $this->safeDispatch(function () use ($event) {
            $order = Order::find($event->orderId);
            if (! $order) return;
            $data = WebhookEventMapper::mapOrder($order);
            WebhookDispatcher::dispatch('order.delivered', $data);
        }, 'order.delivered');
    }

    public function onPaymentFailed(PaymentFailed $event): void
    {
        $this->safeDispatch(function () use ($event) {
            $data = [
                'order_number' => $event->orderNumber,
                'status' => $event->status,
                'payment_id' => $event->paymentId,
            ];
            WebhookDispatcher::dispatch('payment.failed', $data);
        }, 'payment.failed');
    }

    public function onReviewApproved(ReviewApproved $event): void
    {
        $this->safeDispatch(function () use ($event) {
            $review = Review::find($event->reviewId);
            if (! $review) return;
            $data = WebhookEventMapper::mapReview($review);
            WebhookDispatcher::dispatch('review.created', $data);
        }, 'review.created');
    }

    public function onQuestionAnswered(QuestionAnswered $event): void
    {
        $this->safeDispatch(function () use ($event) {
            $question = Question::find($event->questionId);
            if (! $question) return;
            $data = WebhookEventMapper::mapQuestion($question);
            WebhookDispatcher::dispatch('question.created', $data);
        }, 'question.created');
    }

    /**
     * Isolate webhook mapping and dispatching from originating business flows.
     */
    private function safeDispatch(callable $callback, string $eventType): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            $redactor = new LogRedactor();
            $safeMessage = (string) $redactor->redact($e->getMessage());

            Log::channel('shop')->error("Webhook event mapping/dispatch failure for '{$eventType}': {$safeMessage}", [
                'event_type' => $eventType,
                'exception' => get_class($e),
            ]);

            try {
                app(AlertNotifier::class)->send(
                    'warning',
                    'Webhook Dispatch Failure',
                    "Webhook mapping failed for event '{$eventType}': {$safeMessage}"
                );
            } catch (Throwable) {
                // Secondary alert failure must never bubble up
            }
        }
    }
}
