<?php

namespace App\Services;

use App\Models\JobPost;
use App\Models\Skill;
use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\Exception\ElasticsearchException;
use Elastic\Transport\Exception\TransportException;
use Illuminate\Database\Eloquent\Builder;

class SearchService
{
    public const SORTS = ['relevance' => 'Best match', 'newest' => 'Newest', 'salary' => 'Highest salary'];

    /** Max result window: from + size may not pass Elasticsearch's default limit. */
    private const MAX_WINDOW = 10000;

    public function __construct(
        private Client $client,
        private string $index,
        private int $perPage = 15,
        private ?SearchCache $cache = null,
    ) {}

    /**
     * @param  array{skills?: string[], work_mode?: ?string, job_type?: ?string, location?: ?string,
     *               salary_min?: ?int, salary_max?: ?int, sort?: ?string}  $filters
     * @return array{total: int, page: int, per_page: int, last_page: int, sort: string, took_ms: int,
     *               hits: list<array>, facets: array<string, array<string, int>>,
     *               cache_hit: bool, time_ms: float, degraded: bool}
     */
    public function search(string $q, array $filters = [], int $page = 1): array
    {
        $started = hrtime(true);
        $q = trim($q);
        $filters = self::normalizeFilters($filters);
        $page = max(1, min($page, intdiv(self::MAX_WINDOW, $this->perPage)));

        try {
            [$result, $hit] = $this->cache
                ? $this->cache->remember($this->cache->key($q, $filters, $page), fn () => $this->query($q, $filters, $page))
                : [$this->query($q, $filters, $page), false];
            $degraded = false;
        } catch (ElasticsearchException|TransportException $e) {
            // Elasticsearch is down or broken: keep the site usable with a simple MySQL search.
            // The fallback result is never cached, so normal results return once ES is back.
            report($e);
            [$result, $hit, $degraded] = [$this->databaseQuery($q, $filters, $page), false, true];
        }

        return $result + [
            'cache_hit' => $hit,
            'time_ms' => round((hrtime(true) - $started) / 1e6, 1),
            'degraded' => $degraded,
        ];
    }

    /**
     * Fallback search with MySQL LIKE: every word must appear in the title, description,
     * company name or a skill. No fuzziness or relevance; facet counts ignore other selections' exclusions.
     */
    private function databaseQuery(string $q, array $filters, int $page): array
    {
        $sort = $filters['sort'] ?? 'newest';
        $base = JobPost::query()->active()
            ->when(isset($filters['salary_min']), fn (Builder $b) => $b->where('salary_max', '>=', $filters['salary_min']))
            ->when(isset($filters['salary_max']), fn (Builder $b) => $b->where('salary_min', '<=', $filters['salary_max']));

        foreach (preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $base->where(fn (Builder $w) => $w->where('title', 'like', $like)
                ->orWhere('description', 'like', $like)
                ->orWhereHas('company', fn (Builder $c) => $c->where('name', 'like', $like))
                ->orWhereHas('skills', fn (Builder $k) => $k->where('name', 'like', $like)));
        }

        $filtered = (clone $base)
            ->when(isset($filters['work_mode']), fn (Builder $b) => $b->where('work_mode', $filters['work_mode']))
            ->when(isset($filters['job_type']), fn (Builder $b) => $b->where('job_type', $filters['job_type']))
            ->when(isset($filters['location']), fn (Builder $b) => $b->where('location', $filters['location']));
        foreach ($filters['skills'] ?? [] as $skill) {
            $filtered->whereHas('skills', fn (Builder $k) => $k->where('name', $skill));
        }

        $total = (clone $filtered)->count();
        $jobs = (clone $filtered)->with(['company', 'skills'])
            ->when($sort === 'salary', fn (Builder $b) => $b->orderByRaw('salary_max IS NULL')->orderByDesc('salary_max'))
            ->orderByDesc('posted_at')->orderByDesc('id')
            ->forPage($page, $this->perPage)->get();

        $ids = (clone $filtered)->pluck('id');
        $count = fn (string $column) => JobPost::whereKey($ids)->whereNotNull($column)
            ->selectRaw("{$column} as v, count(*) as c")->groupBy($column)->orderByDesc('c')->limit(15)->pluck('c', 'v')->all();

        return [
            'total' => $total,
            'page' => $page,
            'per_page' => $this->perPage,
            'last_page' => max(1, (int) ceil($total / $this->perPage)),
            'sort' => $sort,
            'took_ms' => 0,
            'hits' => $jobs->map(fn (JobPost $job) => JobIndexer::toDocument($job) + [
                'score' => null,
                'highlight' => ['title' => null, 'description' => []],
            ])->all(),
            'facets' => [
                'skills' => Skill::query()
                    ->join('job_post_skill', 'skills.id', '=', 'job_post_skill.skill_id')
                    ->whereIn('job_post_skill.job_post_id', $ids)
                    ->selectRaw('skills.name, count(*) as c')->groupBy('skills.name')->orderByDesc('c')->limit(30)
                    ->pluck('c', 'name')->all(),
                'work_mode' => $count('work_mode'),
                'job_type' => $count('job_type'),
                'location' => $count('location'),
            ],
        ];
    }

    /** Runs the search against Elasticsearch (no caching). */
    private function query(string $q, array $filters, int $page): array
    {
        $sort = $filters['sort'] ?? ($q === '' ? 'newest' : 'relevance');

        $facetFilters = $this->facetFilters($filters);

        $response = $this->client->search([
            'index' => $this->index,
            'body' => [
                'from' => ($page - 1) * $this->perPage,
                'size' => $this->perPage,
                'track_total_hits' => true,
                'query' => [
                    'bool' => [
                        'must' => [$this->textQuery($q)],
                        'filter' => $this->baseFilters($filters),
                    ],
                ],
                // Facet filters go in post_filter so each facet's counts can ignore its own selection.
                'post_filter' => ['bool' => ['filter' => array_merge(...array_values($facetFilters))]],
                'aggs' => $this->aggregations($facetFilters),
                'sort' => $this->sort($sort),
                'highlight' => [
                    'encoder' => 'html',
                    'pre_tags' => ['<mark>'],
                    'post_tags' => ['</mark>'],
                    'fields' => [
                        'title' => ['number_of_fragments' => 0],
                        'description' => ['fragment_size' => 160, 'number_of_fragments' => 2],
                    ],
                ],
            ],
        ])->asArray();

        $total = $response['hits']['total']['value'];

        return [
            'total' => $total,
            'page' => $page,
            'per_page' => $this->perPage,
            'last_page' => max(1, (int) ceil(min($total, self::MAX_WINDOW) / $this->perPage)),
            'sort' => $sort,
            'took_ms' => $response['took'],
            'hits' => array_map(fn (array $hit) => $hit['_source'] + [
                'score' => $hit['_score'],
                'highlight' => [
                    'title' => $hit['highlight']['title'][0] ?? null,
                    'description' => $hit['highlight']['description'] ?? [],
                ],
            ], $response['hits']['hits']),
            'facets' => collect($response['aggregations'])
                ->map(fn (array $agg) => collect($agg['values']['buckets'])->pluck('doc_count', 'key')->all())
                ->all(),
        ];
    }

    /**
     * Which of the given job ids match a query + filters, using the same rules as search().
     * Not cached: used by saved-search alerts.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function matchingIds(string $q, array $filters, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $filters = self::normalizeFilters($filters);

        $response = $this->client->search([
            'index' => $this->index,
            'body' => [
                'size' => count($ids),
                '_source' => false,
                'query' => [
                    'bool' => [
                        'must' => [$this->textQuery(trim($q))],
                        'filter' => array_merge(
                            $this->baseFilters($filters),
                            array_merge(...array_values($this->facetFilters($filters))),
                            [['ids' => ['values' => array_map('strval', $ids)]]],
                        ),
                    ],
                ],
            ],
        ])->asArray();

        return array_map(fn ($hit) => (int) $hit['_id'], $response['hits']['hits']);
    }

    /** Cleans raw request input into the filter shape search() expects. */
    public static function normalizeFilters(array $input): array
    {
        $str = fn ($v) => is_string($v) && trim($v) !== '' ? trim($v) : null;
        $int = fn ($v) => is_numeric($v) && (int) $v >= 0 ? (int) $v : null;

        $skills = collect((array) ($input['skills'] ?? []))
            ->filter(fn ($s) => is_string($s) && trim($s) !== '')
            ->map(fn ($s) => trim($s))->unique()->sort()->values()->all();

        return array_filter([
            'skills' => $skills,
            'work_mode' => in_array($input['work_mode'] ?? null, array_keys(JobPost::WORK_MODES), true) ? $input['work_mode'] : null,
            'job_type' => in_array($input['job_type'] ?? null, array_keys(JobPost::JOB_TYPES), true) ? $input['job_type'] : null,
            'location' => $str($input['location'] ?? null),
            'salary_min' => $int($input['salary_min'] ?? null),
            'salary_max' => $int($input['salary_max'] ?? null),
            'sort' => array_key_exists($input['sort'] ?? '', self::SORTS) ? $input['sort'] : null,
        ], fn ($v) => $v !== null && $v !== []);
    }

    private function textQuery(string $q): array
    {
        if ($q === '') {
            return ['match_all' => (object) []];
        }

        return [
            'multi_match' => [
                'query' => $q,
                'fields' => ['title^3', 'skills.text^2', 'company', 'description'],
                'fuzziness' => 'AUTO',
                'prefix_length' => 2,
                'operator' => 'and',
            ],
        ];
    }

    /** Filters that are not facets: always applied to hits and to every facet count. */
    private function baseFilters(array $f): array
    {
        $filters = [['term' => ['is_active' => true]]];

        if (isset($f['salary_min'])) {
            $filters[] = ['range' => ['salary_max' => ['gte' => $f['salary_min']]]];
        }
        if (isset($f['salary_max'])) {
            $filters[] = ['range' => ['salary_min' => ['lte' => $f['salary_max']]]];
        }

        return $filters;
    }

    /** @return array<string, list<array>> facet name => its filter clauses */
    private function facetFilters(array $f): array
    {
        return [
            // Skills combine with AND: a job must have every selected skill.
            'skills' => array_map(fn ($s) => ['term' => ['skills' => $s]], $f['skills'] ?? []),
            'work_mode' => isset($f['work_mode']) ? [['term' => ['work_mode' => $f['work_mode']]]] : [],
            'job_type' => isset($f['job_type']) ? [['term' => ['job_type' => $f['job_type']]]] : [],
            'location' => isset($f['location']) ? [['term' => ['location.keyword' => $f['location']]]] : [],
        ];
    }

    private function aggregations(array $facetFilters): array
    {
        $fields = [
            'skills' => ['skills', 30],
            'work_mode' => ['work_mode', 10],
            'job_type' => ['job_type', 10],
            'location' => ['location.keyword', 15],
        ];

        $aggs = [];
        foreach ($fields as $name => [$field, $size]) {
            // Single-choice facets ignore their own selection so other options keep their counts.
            // Skills are AND-ed, so their counts include the current skill selection.
            $others = $name === 'skills'
                ? $facetFilters
                : array_diff_key($facetFilters, [$name => true]);

            $aggs[$name] = [
                'filter' => ['bool' => ['filter' => array_merge([], ...array_values($others))]],
                'aggs' => ['values' => ['terms' => ['field' => $field, 'size' => $size]]],
            ];
        }

        return $aggs;
    }

    private function sort(string $sort): array
    {
        return match ($sort) {
            'newest' => [['posted_at' => 'desc'], ['id' => 'desc']],
            'salary' => [['salary_max' => ['order' => 'desc', 'missing' => '_last']], ['posted_at' => 'desc']],
            default => ['_score', ['posted_at' => 'desc']],
        };
    }
}
