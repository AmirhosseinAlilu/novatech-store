<?php

namespace App\Http\Controllers\Api\V1\Admin\Blog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Blog\BulkCommentRequest;
use App\Http\Requests\Admin\Blog\RejectCommentRequest;
use App\Http\Resources\Admin\Blog\AdminCommentResource;
use App\Models\BlogPost;
use App\Models\Comment;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class AdminCommentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $status = $request->string('status')->trim()->toString();
        $postId = $request->input('post_id');
        $search = $request->string('q')->trim()->toString();
        $perPage = min(100, max(1, (int) $request->input('per_page', 20)));

        $query = Comment::query()
            ->with(['post:id,title,slug', 'user:id,name,email', 'moderator:id,name'])
            ->orderBy('id', 'desc');

        if ($status !== '' && in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $query->where('status', $status);
        }

        if ($postId) {
            $query->where('blog_post_id', $postId);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('body', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
            });
        }

        $paginator = $query->paginate($perPage);

        // Compute tab counts
        $counts = [
            'all' => Comment::count(),
            'pending' => Comment::where('status', 'pending')->count(),
            'approved' => Comment::where('status', 'approved')->count(),
            'rejected' => Comment::where('status', 'rejected')->count(),
        ];

        return response()->json([
            'data' => AdminCommentResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'counts' => $counts,
            ],
        ], Response::HTTP_OK);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $comment = Comment::findOrFail($id);

        if ($comment->status !== 'approved') {
            DB::transaction(function () use ($comment, $user) {
                $comment->update([
                    'status' => 'approved',
                    'rejection_reason' => null,
                    'moderated_by' => $user->id,
                    'moderated_at' => now(),
                ]);

                $approvedCount = Comment::where('blog_post_id', $comment->blog_post_id)
                    ->where('status', 'approved')
                    ->count();

                BlogPost::where('id', $comment->blog_post_id)->update(['comments_count' => $approvedCount]);

                AuditLogger::record('comments.approved', 'comments', $comment->id, $user->id, [
                    'blog_post_id' => $comment->blog_post_id,
                ]);
            });
        }

        return (new AdminCommentResource($comment->fresh(['post', 'user', 'moderator'])))
            ->response()
            ->setStatusCode(Response::HTTP_OK);
    }

    public function reject(RejectCommentRequest $request, int $id): JsonResponse
    {
        $user = $request->user();
        $comment = Comment::findOrFail($id);
        $reason = $request->validated('reason');

        if ($comment->status !== 'rejected' || $comment->rejection_reason !== $reason) {
            DB::transaction(function () use ($comment, $user, $reason) {
                $comment->update([
                    'status' => 'rejected',
                    'rejection_reason' => $reason,
                    'moderated_by' => $user->id,
                    'moderated_at' => now(),
                ]);

                $approvedCount = Comment::where('blog_post_id', $comment->blog_post_id)
                    ->where('status', 'approved')
                    ->count();

                BlogPost::where('id', $comment->blog_post_id)->update(['comments_count' => $approvedCount]);

                AuditLogger::record('comments.rejected', 'comments', $comment->id, $user->id, [
                    'blog_post_id' => $comment->blog_post_id,
                    'reason' => $reason,
                ]);
            });
        }

        return (new AdminCommentResource($comment->fresh(['post', 'user', 'moderator'])))
            ->response()
            ->setStatusCode(Response::HTTP_OK);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $comment = Comment::findOrFail($id);

        DB::transaction(function () use ($comment, $user) {
            $wasApproved = $comment->status === 'approved';
            $postId = $comment->blog_post_id;
            $commentId = $comment->id;

            $comment->delete();

            if ($wasApproved) {
                $approvedCount = Comment::where('blog_post_id', $postId)
                    ->where('status', 'approved')
                    ->count();

                BlogPost::where('id', $postId)->update(['comments_count' => $approvedCount]);
            }

            AuditLogger::record('comments.deleted', 'comments', $commentId, $user->id, [
                'blog_post_id' => $postId,
            ]);
        });

        return response()->json(['message' => 'Comment deleted successfully.'], Response::HTTP_OK);
    }

    public function bulk(BulkCommentRequest $request): JsonResponse
    {
        $user = $request->user();
        $action = $request->validated('action');
        $ids = $request->validated('ids');
        $reason = $request->validated('reason');

        $processed = 0;
        $failed = 0;
        $results = [];

        foreach ($ids as $id) {
            $comment = Comment::find($id);
            if (! $comment) {
                $failed++;
                $results[] = ['id' => $id, 'success' => false, 'error' => 'not_found'];
                continue;
            }

            try {
                match ($action) {
                    'approve' => $this->performApprove($comment, $user),
                    'reject' => $this->performReject($comment, $user, (string) $reason),
                    'delete' => $this->performDelete($comment, $user),
                };
                $processed++;
                $results[] = ['id' => $id, 'success' => true];
            } catch (\Throwable $e) {
                $failed++;
                $results[] = ['id' => $id, 'success' => false, 'error' => $e->getMessage()];
            }
        }

        return response()->json([
            'processed' => $processed,
            'failed' => $failed,
            'items' => $results,
        ], Response::HTTP_OK);
    }

    private function performApprove(Comment $comment, $user): void
    {
        if ($comment->status === 'approved') {
            return;
        }

        DB::transaction(function () use ($comment, $user) {
            $comment->update([
                'status' => 'approved',
                'rejection_reason' => null,
                'moderated_by' => $user->id,
                'moderated_at' => now(),
            ]);

            $approvedCount = Comment::where('blog_post_id', $comment->blog_post_id)
                ->where('status', 'approved')
                ->count();

            BlogPost::where('id', $comment->blog_post_id)->update(['comments_count' => $approvedCount]);

            AuditLogger::record('comments.approved', 'comments', $comment->id, $user->id, [
                'blog_post_id' => $comment->blog_post_id,
            ]);
        });
    }

    private function performReject(Comment $comment, $user, string $reason): void
    {
        if ($comment->status === 'rejected' && $comment->rejection_reason === $reason) {
            return;
        }

        DB::transaction(function () use ($comment, $user, $reason) {
            $comment->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'moderated_by' => $user->id,
                'moderated_at' => now(),
            ]);

            $approvedCount = Comment::where('blog_post_id', $comment->blog_post_id)
                ->where('status', 'approved')
                ->count();

            BlogPost::where('id', $comment->blog_post_id)->update(['comments_count' => $approvedCount]);

            AuditLogger::record('comments.rejected', 'comments', $comment->id, $user->id, [
                'blog_post_id' => $comment->blog_post_id,
                'reason' => $reason,
            ]);
        });
    }

    private function performDelete(Comment $comment, $user): void
    {
        DB::transaction(function () use ($comment, $user) {
            $wasApproved = $comment->status === 'approved';
            $postId = $comment->blog_post_id;
            $commentId = $comment->id;

            $comment->delete();

            if ($wasApproved) {
                $approvedCount = Comment::where('blog_post_id', $postId)
                    ->where('status', 'approved')
                    ->count();

                BlogPost::where('id', $postId)->update(['comments_count' => $approvedCount]);
            }

            AuditLogger::record('comments.deleted', 'comments', $commentId, $user->id, [
                'blog_post_id' => $postId,
            ]);
        });
    }
}
