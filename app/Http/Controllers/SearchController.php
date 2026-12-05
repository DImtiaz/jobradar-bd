<?php

namespace App\Http\Controllers;

use App\Models\JobPost;
use App\Services\SearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class SearchController extends Controller
{
    public function __construct(private SearchService $search) {}

    public function index(Request $request): View
    {
        [$q, $filters, $page] = $this->input($request);
        $result = $this->search->search($q, $filters, $page);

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
        ]);
    }

    public function api(Request $request): JsonResponse
    {
        [$q, $filters, $page] = $this->input($request);
        $result = $this->search->search($q, $filters, $page);

        return response()->json([
            'query' => $q,
            'filters' => $filters,
            'meta' => collect($result)->only(['total', 'page', 'per_page', 'last_page', 'sort', 'took_ms']),
            'data' => array_map(fn (array $hit) => $hit + ['url' => route('jobs.show', $hit['slug'])], $result['hits']),
            'facets' => $result['facets'],
        ]);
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
