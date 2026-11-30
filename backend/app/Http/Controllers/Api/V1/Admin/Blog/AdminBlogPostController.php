<?php

namespace App\Http\Controllers\Api\V1\Admin\Blog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Blog\StoreBlogPostRequest;
use App\Http\Requests\Admin\Blog\UpdateBlogPostRequest;
use App\Http\Resources\Admin\Blog\AdminBlogPostResource;
use App\Models\BlogPost;
use App\Services\AuditLogger;
use App\Services\ImageProcessor;
use App\Support\CacheVersion;
use App\Support\Content\BlockValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class AdminBlogPostController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $status = $request->string('status')->trim()->toString();
        $categoryId = $request->input('category_id');
        $tagId = $request->input('tag_id');
        $search = $request->string('q')->trim()->toString();
        $trashed = $request->boolean('trashed');
        $perPage = min(100, max(1, (int) $request->input('per_page', 15)));

        $query = BlogPost::query()
            ->with(['category:id,name,slug', 'tags:id,name,slug', 'author:id,name'])
            ->orderBy('id', 'desc');

        if ($trashed) {
            $query->onlyTrashed();
        }

        if ($status !== '' && in_array($status, ['draft', 'published'], true)) {
            $query->where('status', $status);
        }

        if ($categoryId) {
            $query->where('category_id', $categoryId);
        }

        if ($tagId) {
            $query->whereHas('tags', fn ($q) => $q->where('blog_tags.id', $tagId));
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%");
            });
        }

        return AdminBlogPostResource::collection($query->paginate($perPage));
    }

    public function store(StoreBlogPostRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $validated['blocks'] = BlockValidator::validate($validated['blocks']);
        $validated['reading_minutes'] = BlockValidator::calculateReadingMinutes($validated['blocks']);
        $validated['author_id'] = $user->id;

        if (empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['title']) ?: ('post-' . Str::random(8));
        }

        if ($validated['status'] === 'published' && empty($validated['published_at'])) {
            $validated['published_at'] = now();
        }

        $tagIds = $validated['tag_ids'] ?? [];
        unset($validated['tag_ids']);

        $post = DB::transaction(function () use ($validated, $tagIds, $user) {
            $post = BlogPost::create($validated);
            if (! empty($tagIds)) {
                $post->tags()->sync($tagIds);
            }

            AuditLogger::record('blog.post_created', 'blog_posts', $post->id, $user->id, [
                'title' => $post->title,
                'slug' => $post->slug,
                'status' => $post->status,
            ]);

            CacheVersion::bump('content');

            return $post->load(['category', 'tags', 'author']);
        });

        return (new AdminBlogPostResource($post))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(int $id): AdminBlogPostResource
    {
        $post = BlogPost::withTrashed()
            ->with(['category', 'tags', 'author'])
            ->findOrFail($id);

        return new AdminBlogPostResource($post);
    }

    public function update(UpdateBlogPostRequest $request, int $id): JsonResponse
    {
        $user = $request->user();
        $post = BlogPost::findOrFail($id);
        $validated = $request->validated();

        $validated['blocks'] = BlockValidator::validate($validated['blocks']);
        $validated['reading_minutes'] = BlockValidator::calculateReadingMinutes($validated['blocks']);

        if ($validated['status'] === 'published' && empty($validated['published_at']) && empty($post->published_at)) {
            $validated['published_at'] = now();
        }

        $tagIds = $validated['tag_ids'] ?? [];
        unset($validated['tag_ids']);

        DB::transaction(function () use ($post, $validated, $tagIds, $user) {
            $oldSlug = $post->slug;
            $post->fill($validated);

            AuditLogger::recordDiff('blog.post_updated', $post, [
                'title', 'slug', 'category_id', 'status', 'published_at', 'comments_enabled',
            ], $user->id);

            $post->save();

            if (isset($validated['tag_ids']) || ! empty($tagIds)) {
                $post->tags()->sync($tagIds);
            }

            CacheVersion::bump('content');
        });

        return (new AdminBlogPostResource($post->fresh(['category', 'tags', 'author'])))
            ->response()
            ->setStatusCode(Response::HTTP_OK);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $post = BlogPost::findOrFail($id);

        $post->delete();

        AuditLogger::record('blog.post_deleted', 'blog_posts', $post->id, $user->id, [
            'title' => $post->title,
        ]);

        CacheVersion::bump('content');

        return response()->json(['message' => 'Post deleted successfully.'], Response::HTTP_OK);
    }

    public function restore(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $post = BlogPost::onlyTrashed()->findOrFail($id);

        $post->restore();

        AuditLogger::record('blog.post_restored', 'blog_posts', $post->id, $user->id, [
            'title' => $post->title,
        ]);

        CacheVersion::bump('content');

        return (new AdminBlogPostResource($post->fresh(['category', 'tags', 'author'])))
            ->response()
            ->setStatusCode(Response::HTTP_OK);
    }

    public function publish(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $post = BlogPost::findOrFail($id);

        $post->status = 'published';
        if (! $post->published_at) {
            $post->published_at = now();
        }
        $post->save();

        AuditLogger::record('blog.post_published', 'blog_posts', $post->id, $user->id, [
            'title' => $post->title,
            'published_at' => $post->published_at?->toISOString(),
        ]);

        CacheVersion::bump('content');

        return (new AdminBlogPostResource($post->fresh(['category', 'tags', 'author'])))
            ->response()
            ->setStatusCode(Response::HTTP_OK);
    }

    public function unpublish(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $post = BlogPost::findOrFail($id);

        $post->status = 'draft';
        $post->save();

        AuditLogger::record('blog.post_unpublished', 'blog_posts', $post->id, $user->id, [
            'title' => $post->title,
        ]);

        CacheVersion::bump('content');

        return (new AdminBlogPostResource($post->fresh(['category', 'tags', 'author'])))
            ->response()
            ->setStatusCode(Response::HTTP_OK);
    }

    public function uploadFeaturedImage(Request $request, int $id, ImageProcessor $processor): JsonResponse
    {
        $post = BlogPost::findOrFail($id);

        if (! $request->hasFile('image')) {
            throw ValidationException::withMessages(['image' => ['An image file is required.']]);
        }

        /** @var UploadedFile $file */
        $file = $request->file('image');
        $result = $processor->process($file, 'blog', 'image');

        $alt = $request->string('alt')->trim()->toString() ?: $post->title;

        $post->featured_image_path = $result['path'];
        $post->featured_image_alt = $alt;
        $post->save();

        CacheVersion::bump('content');

        return response()->json([
            'message' => 'Featured image uploaded successfully.',
            'data' => [
                'path' => $result['path'],
                'url' => $post->featuredImageUrl(),
                'alt' => $alt,
            ],
        ], Response::HTTP_OK);
    }
}
