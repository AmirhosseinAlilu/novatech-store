<?php

namespace App\Http\Controllers\Api\V1\Admin\Search;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Search\StoreSynonymRequest;
use App\Http\Requests\Admin\Search\UpdateSynonymRequest;
use App\Models\Search\SearchSynonym;
use App\Services\Search\SearchOutboxService;
use App\Support\ApiResponse;
use App\Support\TextNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SynonymsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = SearchSynonym::query()->latest('id');

        if ($request->filled('q')) {
            $q = TextNormalizer::normalise((string) $request->query('q'));
            $query->whereJsonContains('terms', $q)
                ->orWhere('terms', 'like', '%' . TextNormalizer::escapeLike($q) . '%');
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $perPage = max(1, min((int) $request->query('per_page', 20), 100));
        $paginator = $query->paginate($perPage);

        return ApiResponse::success(
            $paginator->items(),
            ApiResponse::paginationMeta($paginator)
        );
    }

    public function store(StoreSynonymRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $terms = array_values(array_unique(array_filter(array_map(
            fn ($t) => TextNormalizer::normalise((string) $t),
            $validated['terms']
        ))));

        if (count($terms) < 2) {
            return ApiResponse::error(
                'invalid_terms',
                'A synonym group must contain at least 2 distinct terms after normalization.',
                422,
                'terms'
            );
        }

        $synonym = SearchSynonym::create([
            'terms' => $terms,
            'is_active' => $validated['is_active'] ?? true,
            'created_by' => $request->user()?->id,
        ]);

        SearchOutboxService::enqueueSettings();

        return ApiResponse::success($synonym, [], 201);
    }

    public function show(int $id): JsonResponse
    {
        $synonym = SearchSynonym::findOrFail($id);

        return ApiResponse::success($synonym);
    }

    public function update(UpdateSynonymRequest $request, int $id): JsonResponse
    {
        $synonym = SearchSynonym::findOrFail($id);
        $validated = $request->validated();

        if (isset($validated['terms'])) {
            $terms = array_values(array_unique(array_filter(array_map(
                fn ($t) => TextNormalizer::normalise((string) $t),
                $validated['terms']
            ))));

            if (count($terms) < 2) {
                return ApiResponse::error(
                    'invalid_terms',
                    'A synonym group must contain at least 2 distinct terms after normalization.',
                    422,
                    'terms'
                );
            }
            $synonym->terms = $terms;
        }

        if (isset($validated['is_active'])) {
            $synonym->is_active = (bool) $validated['is_active'];
        }

        $synonym->save();

        SearchOutboxService::enqueueSettings();

        return ApiResponse::success($synonym);
    }

    public function destroy(int $id): JsonResponse
    {
        $synonym = SearchSynonym::findOrFail($id);
        $synonym->delete();

        SearchOutboxService::enqueueSettings();

        return ApiResponse::success(['id' => $id, 'deleted' => true]);
    }

    public function preview(Request $request): JsonResponse
    {
        $term = TextNormalizer::normalise((string) $request->query('term', ''));
        if ($term === '') {
            return ApiResponse::success([
                'term' => $term,
                'synonyms' => [],
            ]);
        }

        $groups = SearchSynonym::query()
            ->where('is_active', true)
            ->get();

        $matchingSynonyms = [];
        foreach ($groups as $group) {
            $terms = is_array($group->terms) ? $group->terms : [];
            if (in_array($term, $terms, true)) {
                foreach ($terms as $t) {
                    if ($t !== $term) {
                        $matchingSynonyms[] = $t;
                    }
                }
            }
        }

        return ApiResponse::success([
            'term' => $term,
            'synonyms' => array_values(array_unique($matchingSynonyms)),
        ]);
    }
}
