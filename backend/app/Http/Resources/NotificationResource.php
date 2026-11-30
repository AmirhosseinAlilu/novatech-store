<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One bell entry — what a notification looks like in the list.
 *
 * `url` is a relative frontend path only — the API never sends an external
 * or absolute link because a notification's job is to bring the customer
 * back into the shop, not to send them somewhere else.
 */
final class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = $this->data ?? [];

        return [
            'id' => $this->id,
            'type' => class_basename($this->type),
            'title' => $data['title'] ?? '',
            'body' => $data['body'] ?? '',
            'url' => $this->safeUrl($data['url'] ?? null),
            'data' => array_intersect_key($data, ['order_number' => true]),
            'read_at' => $this->read_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }

    /**
     * The link only survives if it is a relative frontend path — anything
     * else (a scheme, a protocol-relative host, or javascript:) is stripped
     * rather than navigated to.
     */
    private function safeUrl(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        if (! str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return null;
        }

        return $url;
    }
}
