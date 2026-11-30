<?php

namespace App\Http\Controllers\Api\V1\Blog;

use App\Http\Controllers\Controller;
use App\Http\Resources\Blog\BlogTagResource;
use App\Models\BlogTag;
use App\Support\CacheVersion;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class IndexTagController extends Controller
{
    public function __invoke(): AnonymousResourceCollection
    {
        $tags = CacheVersion::remember('content', 'blog:tags:top30', function () {
            return BlogTag::query()
                ->withCount(['posts' => fn ($q) => $q->published()])
                ->having('posts_count', '>', 0)
                ->orderBy('posts_count', 'desc')
                ->limit(30)
                ->get();
        }, 60);

        return BlogTagResource::collection($tags);
    }
}
