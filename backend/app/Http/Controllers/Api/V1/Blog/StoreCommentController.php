<?php

namespace App\Http\Controllers\Api\V1\Blog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Blog\StoreCommentRequest;
use App\Http\Resources\Blog\CommentResource;
use App\Models\BlogPost;
use App\Models\Comment;
use App\Support\Text\LinkDetector;
use App\Support\Text\UserTextSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class StoreCommentController extends Controller
{
    public function __invoke(StoreCommentRequest $request, string $slug): JsonResponse
    {
        $user = $request->user();

        $post = BlogPost::query()->published()->where('slug', $slug)->first();
        if (! $post) {
            throw new NotFoundHttpException('Blog post not found.');
        }

        if (! $post->comments_enabled) {
            return response()->json([
                'message' => 'Comments are disabled for this post.',
                'error' => 'comments_disabled',
            ], Response::HTTP_FORBIDDEN);
        }

        $rawBody = (string) $request->validated('body');

        // 1. Spam guard: link / domain / email / phone check
        if (LinkDetector::contains($rawBody)) {
            throw ValidationException::withMessages([
                'body' => ['Links, email addresses, and phone numbers are not allowed in comments.'],
            ]);
        }

        // 2. Rate limit: 5/hour and 20/day per user
        $oneHourAgo = Carbon::now()->subHour();
        $oneDayAgo = Carbon::now()->subDay();

        $countLastHour = Comment::where('user_id', $user->id)->where('created_at', '>=', $oneHourAgo)->count();
        if ($countLastHour >= 5) {
            return response()->json([
                'message' => 'You have exceeded the hourly comment limit.',
                'error' => 'rate_limit_exceeded',
            ], Response::HTTP_TOO_MANY_REQUESTS);
        }

        $countLastDay = Comment::where('user_id', $user->id)->where('created_at', '>=', $oneDayAgo)->count();
        if ($countLastDay >= 20) {
            return response()->json([
                'message' => 'You have exceeded the 24-hour comment limit.',
                'error' => 'rate_limit_exceeded',
            ], Response::HTTP_TOO_MANY_REQUESTS);
        }

        // 3. Clean and hash
        $cleanBody = UserTextSanitizer::clean($rawBody);
        $bodyHash = UserTextSanitizer::hash($cleanBody);

        // 4. Duplicate check
        $exists = Comment::where('user_id', $user->id)
            ->where('blog_post_id', $post->id)
            ->where('body_hash', $bodyHash)
            ->exists();

        if ($exists) {
            return response()->json([
                'message' => 'You have already submitted this comment on this post.',
                'error' => 'duplicate_comment',
            ], Response::HTTP_CONFLICT);
        }

        $autoApprove = (bool) config('shop.comments.auto_approve', false);
        $status = $autoApprove ? 'approved' : 'pending';

        $comment = DB::transaction(function () use ($post, $user, $cleanBody, $bodyHash, $status, $autoApprove) {
            $comment = Comment::create([
                'blog_post_id' => $post->id,
                'user_id' => $user->id,
                'body' => $cleanBody,
                'body_hash' => $bodyHash,
                'status' => $status,
                'moderated_at' => $autoApprove ? now() : null,
            ]);

            if ($autoApprove) {
                $post->increment('comments_count');
            }

            return $comment;
        });

        $comment->setRelation('user', $user);

        return (new CommentResource($comment))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
