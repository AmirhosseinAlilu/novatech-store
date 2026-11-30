<?php

namespace App\Http\Resources;

use App\Models\AttributeValue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The public shape of one attribute value.
 *
 * `value` is what a customer reads; `slug` is the stable token a filter or a
 * URL carries, so renaming the display value does not break a saved link.
 *
 * `attribute` is the definition this value belongs to, and is present only when
 * the caller loaded it. A variant's `attribute_values` without it are a list of
 * bare words — "Red" with no way to know it is a Colour — so anything rendering
 * a variant picker loads the relation and gets the label here.
 *
 * @mixin AttributeValue
 */
final class AttributeValueResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'attribute_id' => $this->attribute_id,
            'value' => $this->value,
            'slug' => $this->slug,
            'sort_order' => $this->sort_order,
            'attribute' => new AttributeResource($this->whenLoaded('attribute')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
