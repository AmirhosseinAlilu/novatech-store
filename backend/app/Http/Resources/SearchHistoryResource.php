<?php

namespace App\Http\Resources;

use App\Models\SearchHistory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of a user's search history.
 *
 * Deliberately thin: the term, the count of times it was searched, and the
 * last time it was. Nothing else about the row is a customer's business —
 * the normalized key is an implementation detail, and the user id is theirs
 * anyway.
 *
 * @mixin SearchHistory
 */
final class SearchHistoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'term' => $this->term,
            'search_count' => $this->search_count,
            'last_searched_at' => $this->last_searched_at?->toISOString(),
        ];
    }
}
