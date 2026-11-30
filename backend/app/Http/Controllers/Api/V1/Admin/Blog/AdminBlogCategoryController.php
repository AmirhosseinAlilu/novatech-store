<?php

namespace App\Http\Controllers\Api\V1\Admin\Blog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Blog\StoreBlogCategoryRequest;
use App\Http\Requests\Admin\Blog\UpdateBlogCategoryRequest;
use App\Http\Resources\Blog\BlogCategoryResource;
use App\Models\BlogCategory;
use App\Services\AuditLogger;
use App\Support\CacheVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class AdminBlogCategoryController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $categories = BlogCategory::query()
            ->ordered()
            ->withCount('posts')
            ->get();

        return BlogCategoryResource::collection($categories);
    }

    public function store(StoreBlogCategoryRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        if (empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['name']) ?: ('cat-' . Str::random(8));
        }

        $category = BlogCategory::create($validated);

        AuditLogger::record('blog.category_created', 'blog_categories', $category->id, $user->id, [
            'name' => $category->name,
            'slug' => $category->slug,
        ]);

        CacheVersion::bump('content');

        return (new BlogCategoryResource($category))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(UpdateBlogCategoryRequest $request, int $id): JsonResponse
    {
        $user = $request->user();
        $category = BlogCategory::findOrFail($id);
        $validated = $request->validated();

        $category->fill($validated);

        AuditLogger::recordDiff('blog.category_updated', $category, [
            'name', 'slug', 'is_active', 'sort_order',
        ], $user->id);

        $category->save();

        CacheVersion::bump('content');

        return (new BlogCategoryResource($category))
            ->response()
            ->setStatusCode(Response::HTTP_OK);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $category = BlogCategory::findOrFail($id);

        // Cannot delete category that still has posts
        if ($category->posts()->exists()) {
            return response()->json([
                'message' => 'Cannot delete category because it still contains posts.',
                'error' => 'category_not_empty',
            ], Response::HTTP_CONFLICT);
        }

        $category->delete();

        AuditLogger::record('blog.category_deleted', 'blog_categories', $category->id, $user->id, [
            'name' => $category->name,
        ]);

        CacheVersion::bump('content');

        return response()->json(['message' => 'Category deleted successfully.'], Response::HTTP_OK);
    }

    public function reorder(Request $request): JsonResponse
    {
        $order = $request->input('order', []);
        if (is_array($order)) {
            DB::transaction(function () use ($order) {
                foreach ($order as $sortOrder => $catId) {
                    BlogCategory::where('id', $catId)->update(['sort_order' => (int) $sortOrder]);
                }
            });

            CacheVersion::bump('content');
        }

        return response()->json(['message' => 'Category order saved successfully.'], Response::HTTP_OK);
    }
}
