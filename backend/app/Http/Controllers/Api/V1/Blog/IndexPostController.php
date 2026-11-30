<?php

namespace App\Http\Controllers\Api\V1\Blog;

use App\Http\Controllers\Controller;
use App\Http\Resources\Blog\BlogPostCardResource;
use App\Models\BlogPost;
use App\Support\CacheVersion;
use App\Support\TextNormalizer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class IndexPostController extends Controller
{
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $categorySlug = $request->string('category')->trim()->toString();
        $tagSlug = $request->string('tag')->trim()->toString();
        $search = $request->string('q')->trim()->toString();
        $page = max(1, (int) $request->input('page', 1));
        $perPage = min(30, max(1, (int) $request->input('per_page', 12)));

        $cacheKey = "blog:posts:list:" . md5(json_encode([
            'cat' => $categorySlug,
            'tag' => $tagSlug,
            'q' => $search,
            'p' => $page,
            'pp' => $perPage,
        ]));

        $paginator = CacheVersion::remember('content', $cacheKey, function () use ($categorySlug, $tagSlug, $search, $perPage) {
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

            return $query->paginate($perPage);
        }, 60);

        return BlogPostCardResource::collection($paginator);
    }
}
