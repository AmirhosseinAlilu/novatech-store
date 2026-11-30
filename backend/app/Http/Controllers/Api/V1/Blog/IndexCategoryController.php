<?php

namespace App\Http\Controllers\Api\V1\Blog;

use App\Http\Controllers\Controller;
use App\Http\Resources\Blog\BlogCategoryResource;
use App\Models\BlogCategory;
use App\Support\CacheVersion;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class IndexCategoryController extends Controller
{
    public function __invoke(): AnonymousResourceCollection
    {
        $categories = CacheVersion::remember('content', 'blog:categories:active', function () {
            return BlogCategory::query()
                ->active()
                ->ordered()
                ->withCount(['posts' => fn ($q) => $q->published()])
                ->get();
        }, 60);

        return BlogCategoryResource::collection($categories);
    }
}
