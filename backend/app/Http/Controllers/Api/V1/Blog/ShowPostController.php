<?php

namespace App\Http\Controllers\Api\V1\Blog;

use App\Http\Controllers\Controller;
use App\Http\Resources\Blog\BlogPostDetailResource;
use App\Models\BlogPost;
use App\Support\CacheVersion;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ShowPostController extends Controller
{
    public function __invoke(string $slug): BlogPostDetailResource
    {
        $cacheKey = "blog:posts:detail:{$slug}";

        $post = CacheVersion::remember('content', $cacheKey, function () use ($slug) {
            $post = BlogPost::query()
                ->published()
                ->where('slug', $slug)
                ->with(['category:id,name,slug', 'tags:id,name,slug', 'author:id,name'])
                ->first();

            if (! $post) {
                throw new NotFoundHttpException('Blog post not found.');
            }

            // 1. Fetch 4 related published posts (same category or shared tags)
            $tagIds = $post->tags->pluck('id')->all();
            $related = BlogPost::query()
                ->published()
                ->where('id', '!=', $post->id)
                ->where(function ($q) use ($post, $tagIds) {
                    if ($post->category_id) {
                        $q->where('category_id', $post->category_id);
                    }
                    if (! empty($tagIds)) {
                        $q->orWhereHas('tags', fn ($tq) => $tq->whereIn('blog_tags.id', $tagIds));
                    }
                })
                ->with(['category:id,name,slug', 'tags:id,name,slug', 'author:id,name'])
                ->orderBy('published_at', 'desc')
                ->limit(4)
                ->get();

            $post->setRelation('related', $related);

            // 2. Prev post (published earlier)
            $prev = BlogPost::query()
                ->published()
                ->where('published_at', '<', $post->published_at)
                ->with(['category:id,name,slug', 'tags:id,name,slug', 'author:id,name'])
                ->orderBy('published_at', 'desc')
                ->orderBy('id', 'desc')
                ->first();

            $post->setRelation('prev', $prev);

            // 3. Next post (published later)
            $next = BlogPost::query()
                ->published()
                ->where('published_at', '>', $post->published_at)
                ->with(['category:id,name,slug', 'tags:id,name,slug', 'author:id,name'])
                ->orderBy('published_at', 'asc')
                ->orderBy('id', 'asc')
                ->first();

            $post->setRelation('next', $next);

            return $post;
        }, 60);

        return new BlogPostDetailResource($post);
    }
}
