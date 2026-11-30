<?php

namespace App\Notifications;

use App\Models\Orders\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Base for every notification tied to an order.
 *
 * Two delivery channels: `database` (the bell list the customer reads) and
 * `mail` (the order confirmation/failure emails), plus a registry seam for
 * future SMS/push — a channel registers itself on the base and the concrete
 * classes pick it up by `via()` overriding.
 *
 * The `dedupe_key` in `data` is what keeps a mail retry from duplicating the
 * bell entry: the `database` channel only delivers when that key does not
 * already exist for the user. Email is at-least-once by design — a retry
 * after a mail failure may send the email again, and that is acceptable
 * because the customer would rather get two mails than none.
 */
abstract class OrderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @var int */
    public $tries = 3;

    /** @var list<int> */
    public $backoff = [60, 300, 900];

    /**
     * `public` not `readonly` — Laravel's SerializesModels restores
     * properties via setValue on unserialize, which readonly rejects, so a
     * queued notification carrying a model must keep the property writable.
     */
    public function __construct(
        public Order $order,
    ) {}

    /**
     * The dedupe key this notification uses — e.g. `order.paid:12`.
     */
    abstract protected function dedupeKey(): string;

    /**
     * The channels the notification is sent on.
     *
     * `database` only when the dedupe key is fresh — a queued retry after a
     * mail failure must not write a second bell entry.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $channels = [];

        if ($notifiable->email) {
            $channels[] = 'mail';
        }

        if (! $this->alreadyNotified($notifiable)) {
            $channels[] = 'database';
        }

        if (method_exists($this, 'toSms')) {
            $channels[] = \App\Notifications\Channels\SmsChannel::class;
        }

        return $channels;
    }

    /**
     * Whether the bell already carries this notification for the user.
     */
    protected function alreadyNotified(object $notifiable): bool
    {
        return $notifiable->notifications()
            ->where('data->dedupe_key', $this->dedupeKey())
            ->exists();
    }

    /**
     * The database payload — the bell's entry.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'dedupe_key' => $this->dedupeKey(),
            'title' => $this->title(),
            'body' => $this->body(),
            'url' => $this->url(),
            'order_number' => $this->order->number,
        ];
    }

    /**
     * The subject for the mail channel.
     */
    abstract protected function title(): string;

    /**
     * The body for the bell list — one line.
     */
    abstract protected function body(): string;

    /**
     * The frontend path the bell entry links to — RELATIVE, never absolute.
     */
    protected function url(): string
    {
        return '/orders/'.$this->order->number;
    }
}
