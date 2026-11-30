<?php

namespace App\Http\Controllers\Api\V1\Returns;

use App\Enums\ReturnStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Returns\UploadReturnImageRequest;
use App\Http\Resources\Returns\ReturnImageResource;
use App\Models\Returns\ReturnImage;
use App\Models\Returns\ReturnRequest;
use App\Services\ImageProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class UploadReturnImageController extends Controller
{
    public function __invoke(
        UploadReturnImageRequest $request,
        ReturnRequest $returnRequest,
        ImageProcessor $imageProcessor
    ): JsonResponse {
        $user = $request->user();

        if ($returnRequest->user_id !== $user->id) {
            abort(403, 'You do not have permission to access this return request.');
        }

        if ($returnRequest->status !== ReturnStatus::Draft) {
            throw ValidationException::withMessages([
                'image' => ['Images can only be uploaded while the return request is in draft status.'],
            ]);
        }

        if ($returnRequest->images()->count() >= 5) {
            throw ValidationException::withMessages([
                'image' => ['You can upload a maximum of 5 images for a return request.'],
            ]);
        }

        $file = $request->file('image');
        $processed = $imageProcessor->process(
            $file,
            profile: 'return',
            field: 'image',
            preserveFormat: true,
            subFolder: (string) $returnRequest->id
        );

        $rawName = basename((string) $file->getClientOriginalName());
        $safeFileName = substr(preg_replace('/[^A-Za-z0-9._-]/', '_', $rawName) ?: basename($processed['path']), 0, 120);

        try {
            $image = ReturnImage::create([
                'return_request_id' => $returnRequest->id,
                'return_item_id' => $request->input('return_item_id'),
                'path' => $processed['path'],
                'thumb_path' => $processed['thumb_path'],
                'file_name' => $safeFileName,
                'mime_type' => $processed['mime'],
                'file_size' => Storage::disk('public')->size($processed['path']),
                'width' => $processed['width'],
                'height' => $processed['height'],
                'sort_order' => $returnRequest->images()->count(),
            ]);
        } catch (Throwable $e) {
            Storage::disk('public')->delete(array_filter([
                $processed['path'],
                $processed['thumb_path'] ?? null,
            ]));
            throw $e;
        }

        return (new ReturnImageResource($image))
            ->response()
            ->setStatusCode(201);
    }
}
