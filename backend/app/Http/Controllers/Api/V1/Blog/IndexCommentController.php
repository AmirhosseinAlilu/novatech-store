<?php

namespace App\Http\Controllers\Api\V1\Blog;

use App\Http\Controllers\Controller;
use App\Http\Resources\Blog\CommentResource;
use App\Models\BlogPost;
use App\Models\Comment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class IndexCommentController extends Controller
{
    public function __invoke(Request $request, string $slug): AnonymousResourceCollection
    {
        $post = BlogPost::query()->published()->where('slug', $slug)->first();
        if (! $post) {
            throw new NotFoundHttpException('Blog post not found.');
        }

        $perPage = min(50, max(1, (int) $request->input('per_page', 10)));

        $comments = Comment::query()
            ->approved()
            ->where('blog_post_id', $post->id)
            ->with(['user:id,name'])
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc')
            ->paginate($perPage);

        return CommentResource::collection($comments);
    }
}
