<?php

namespace App\Http\Controllers\Api\V1\Blog;

use App\Http\Controllers\Controller;
use App\Http\Resources\Blog\AccountCommentResource;
use App\Models\Comment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class IndexAccountCommentController extends Controller
{
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $perPage = min(50, max(1, (int) $request->input('per_page', 10)));

        $comments = Comment::query()
            ->where('user_id', $user->id)
            ->with(['post:id,title,slug'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return AccountCommentResource::collection($comments);
    }
}
