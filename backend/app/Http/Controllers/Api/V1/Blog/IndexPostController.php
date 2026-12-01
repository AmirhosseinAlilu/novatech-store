<?php

namespace App\Http\Controllers\Api\V1\Blog;

use App\Http\Controllers\Controller;
use App\Http\Resources\Blog\BlogPostCardResource;
use App\Models\BlogPost;
use App\Support\CacheVersion;
use App\Support\TextNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class IndexPostController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $categorySlug = $request->string('category')->trim()->toString();
        $tagSlug = $request->string('tag')->trim()->toString();
        $search = $request->string('q')->trim()->toString();
        $page = max(1, (int) $request->input('page', 1));
        $perPage = min(30, max(1, (int) $request->input('per_page', 12)));

        $cacheKey = 'blog:posts:http:'.md5(json_encode([
            'cat' => $categorySlug,
            'tag' => $tagSlug,
            'q' => $search,
            'p' => $page,
            'pp' => $perPage,
        ]));

        $payload = CacheVersion::remember('content', $cacheKey, function () use ($categorySlug, $tagSlug, $search, $perPage, $request): array {
            $query = BlogPost::query()
                ->published()
                ->with(['category:id,name,slug', 'tags:id,name,slug', 'author:id,name'])
                ->orderBy('published_at', 'desc')
                ->orderBy('id', 'desc');

            if ($categorySlug !== '') {
                $query->whereHas('category', fn ($q) => $q->where('slug', $categorySlug));
            }

            if ($tagSlug !== '') {
                $query->whereHas('tags', fn ($q) => $q->where('slug', $tagSlug));
            }

            if ($search !== '') {
                $normal = TextNormalizer::normalize($search);
                $query->where(function ($sub) use ($search, $normal) {
                    $sub->where('title', 'like', "%{$search}%")
                        ->orWhere('title', 'like', "%{$normal}%")
                        ->orWhere('excerpt', 'like', "%{$search}%")
                        ->orWhere('excerpt', 'like', "%{$normal}%");
                });
            }

            $paginator = $query->paginate($perPage);

            return BlogPostCardResource::collection($paginator)->response($request)->getData(true);
        }, 60);

        return response()->json($payload);
    }
}
