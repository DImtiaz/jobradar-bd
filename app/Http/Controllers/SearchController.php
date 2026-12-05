<?php

namespace App\Http\Controllers;

use App\Models\JobPost;
use App\Services\SearchInsights;
use App\Services\SearchService;
use App\Services\TrendingSearches;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class SearchController extends Controller
{
    public function __construct(
        private SearchService $search,
        private TrendingSearches $trending,
        private SearchInsights $insights,
    ) {}

    public function index(Request $request): View
    {
        [$q, $filters, $page] = $this->input($request);
        $result = $this->runSearch($request, $q, $filters, $page, 'web');

        $paginator = new LengthAwarePaginator(
            $result['hits'],
            min($result['total'], $result['last_page'] * $result['per_page']),
            $result['per_page'],
            $result['page'],
            ['path' => $request->url(), 'query' => $request->except('page')],
        );

        return view('search.index', [
            'q' => $q,
            'filters' => $filters,
            'result' => $result,
            'jobs' => $paginator,
            'workModes' => JobPost::WORK_MODES,
            'jobTypes' => JobPost::JOB_TYPES,
            'sorts' => SearchService::SORTS,
            'trending' => $this->trending->top(10),
        ]);
    }

    public function api(Request $request): JsonResponse
    {
        [$q, $filters, $page] = $this->input($request);
        $result = $this->runSearch($request, $q, $filters, $page, 'api');

        return response()->json([
            'query' => $q,
            'filters' => $filters,
            'meta' => collect($result)->only(['total', 'page', 'per_page', 'last_page', 'sort', 'took_ms', 'cache_hit', 'time_ms', 'degraded']),
            'data' => array_map(fn (array $hit) => $hit + ['url' => route('jobs.show', $hit['slug'])], $result['hits']),
            'facets' => $result['facets'],
        ]);
    }

    private function runSearch(Request $request, string $q, array $filters, int $page, string $channel): array
    {
        $result = $this->search->search($q, $filters, $page);

        $this->insights->log($q, $filters, $page, $result, $request->user()?->id, $request->ip(), $channel);

        // Count a term once per search, not once per results page, and skip dead ends.
        if ($page === 1 && $result['total'] > 0) {
            $this->trending->record($q);
        }

        return $result;
    }

    /** @return array{0: string, 1: array, 2: int} */
    private function input(Request $request): array
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'skills' => ['nullable', 'array', 'max:20'],
            'skills.*' => ['string', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
            'salary_min' => ['nullable', 'integer', 'min:0'],
            'salary_max' => ['nullable', 'integer', 'min:0'],
        ]);

        return [
            (string) $request->input('q', ''),
            SearchService::normalizeFilters($request->only(['skills', 'work_mode', 'job_type', 'location', 'salary_min', 'salary_max', 'sort'])),
            (int) $request->input('page', 1),
        ];
    }
}
