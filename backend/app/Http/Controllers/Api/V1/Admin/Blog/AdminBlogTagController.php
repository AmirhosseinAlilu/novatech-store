<?php

namespace App\Http\Controllers\Api\V1\Admin\Blog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Blog\StoreBlogTagRequest;
use App\Http\Requests\Admin\Blog\UpdateBlogTagRequest;
use App\Http\Resources\Blog\BlogTagResource;
use App\Models\BlogTag;
use App\Services\AuditLogger;
use App\Support\CacheVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class AdminBlogTagController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $tags = BlogTag::query()
            ->withCount('posts')
            ->orderBy('id', 'desc')
            ->get();

        return BlogTagResource::collection($tags);
    }

    public function store(StoreBlogTagRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        if (empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['name']) ?: ('tag-' . Str::random(8));
        }

        $tag = BlogTag::create($validated);

        AuditLogger::record('blog.tag_created', 'blog_tags', $tag->id, $user->id, [
            'name' => $tag->name,
            'slug' => $tag->slug,
        ]);

        CacheVersion::bump('content');

        return (new BlogTagResource($tag))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(UpdateBlogTagRequest $request, int $id): JsonResponse
    {
        $user = $request->user();
        $tag = BlogTag::findOrFail($id);
        $validated = $request->validated();

        $tag->fill($validated);

        AuditLogger::recordDiff('blog.tag_updated', $tag, [
            'name', 'slug',
        ], $user->id);

        $tag->save();

        CacheVersion::bump('content');

        return (new BlogTagResource($tag))
            ->response()
            ->setStatusCode(Response::HTTP_OK);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $tag = BlogTag::findOrFail($id);

        // Detaches from posts via cascade or relation detach
        $tag->posts()->detach();
        $tag->delete();

        AuditLogger::record('blog.tag_deleted', 'blog_tags', $tag->id, $user->id, [
            'name' => $tag->name,
        ]);

        CacheVersion::bump('content');

        return response()->json(['message' => 'Tag deleted successfully.'], Response::HTTP_OK);
    }
}
