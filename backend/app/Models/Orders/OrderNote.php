<?php

namespace App\Models\Orders;

use App\Models\Integrations\ApiClient;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An internal note on an order — the margin the fulfilment team writes in.
 *
 * A note is not a status change and not a customer message: it is what a
 * packer, a support agent, an integration client, or a manager records so
 * the next person who opens the order knows what happened off the state
 * machine. Notes are append-only in practice.
 */
class OrderNote extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'order_id',
        'user_id',
        'client_id',
        'author_name',
        'note',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'user_id' => 'integer',
            'client_id' => 'integer',
        ];
    }

    /** @return BelongsTo<\App\Models\Orders\Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ApiClient, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(ApiClient::class, 'client_id');
    }

    /**
     * Resolves human/agent author name for the note.
     */
    public function getAuthorAttribute(): string
    {
        if (! empty($this->author_name)) {
            return $this->author_name;
        }

        if ($this->client !== null) {
            return 'agent:' . $this->client->name;
        }

        return $this->user?->name ?? 'System';
    }
}
