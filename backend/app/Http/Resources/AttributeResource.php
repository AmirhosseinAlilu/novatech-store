<?php

namespace App\Http\Resources;

use App\Models\Attribute;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The public shape of an attribute definition.
 *
 * `type` is emitted as the raw enum string (`variant` / `descriptive`) rather
 * than the enum itself, and `values` is present only when the caller loaded it
 * — the attribute controllers do, so an admin editing an attribute always sees
 * its value list.
 *
 * @mixin Attribute
 */
final class AttributeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'type' => $this->type->value,
            'unit' => $this->unit,
            'is_filterable' => $this->is_filterable,
            'sort_order' => $this->sort_order,
            'values' => AttributeValueResource::collection($this->whenLoaded('values')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
