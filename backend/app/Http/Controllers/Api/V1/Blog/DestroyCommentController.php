<?php

namespace App\Http\Controllers\Api\V1\Blog;

use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use App\Models\Comment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class DestroyCommentController extends Controller
{
    public function __invoke(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        $comment = Comment::where('id', $id)->where('user_id', $user->id)->first();
        if (! $comment) {
            throw new NotFoundHttpException('Comment not found.');
        }

        DB::transaction(function () use ($comment) {
            $wasApproved = $comment->status === 'approved';
            $postId = $comment->blog_post_id;

            $comment->delete();

            if ($wasApproved) {
                $count = Comment::where('blog_post_id', $postId)->where('status', 'approved')->count();
                BlogPost::where('id', $postId)->update(['comments_count' => $count]);
            }
        });

        return response()->json([
            'message' => 'Comment deleted successfully.',
        ], Response::HTTP_OK);
    }
}
