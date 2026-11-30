<?php

namespace App\Http\Resources\Returns;

use App\Models\Returns\ReturnImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin ReturnImage
 */
final class ReturnImageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'return_item_id' => $this->return_item_id,
            'url' => Storage::disk('public')->url($this->path),
            'thumb_url' => $this->thumb_path ? Storage::disk('public')->url($this->thumb_path) : null,
            'file_name' => $this->file_name ?? basename($this->path),
            'mime_type' => $this->mime_type,
            'file_size' => $this->file_size,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
