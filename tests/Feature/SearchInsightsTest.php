<?php

use App\Models\Mongo\SearchLog;
use App\Models\User;
use App\Services\SearchInsights;

beforeEach(fn () => freshMongo());

function logSearch(string $q, int $results, bool $cacheHit = false, int $daysAgo = 0): void
{
    if ($daysAgo) {
        $log = new SearchLog(['query' => $q, 'term' => $q, 'results_count' => $results, 'cache_hit' => $cacheHit, 'took_ms' => 10.0]);
        $log->created_at = now()->subDays($daysAgo);
        $log->save();

        return;
    }

    app(SearchInsights::class)->log($q, [], 1, ['total' => $results, 'cache_hit' => $cacheHit, 'time_ms' => 10.0], null, '10.0.0.1', 'web');
}

test('insights aggregate this week only: top queries, zero results, cache hit rate', function () {
    logSearch('Laravel', 10);
    logSearch('laravel', 10, cacheHit: true);
    logSearch('  LARAVEL ', 10, cacheHit: true);
    logSearch('react', 4);
    logSearch('cobol', 0);
    logSearch('cobol', 0);
    logSearch('fortran', 0);
    logSearch('', 80);                     // empty query: counted in totals, not in query lists
    logSearch('old news', 0, daysAgo: 10); // outside the window

    $insights = app(SearchInsights::class);
    $since = now()->subDays(7);

    expect(collect($insights->topQueries($since))->pluck('count', 'term')->all())
        ->toBe(['laravel' => 3, 'cobol' => 2, 'fortran' => 1, 'react' => 1]);

    expect(collect($insights->zeroResultQueries($since))->pluck('count', 'term')->all())
        ->toBe(['cobol' => 2, 'fortran' => 1]);

    expect($insights->summary($since))->toBe([
        'searches' => 8, 'cache_hits' => 2, 'hit_rate' => 25.0, 'avg_ms' => 10.0, 'zero_results' => 3,
    ]);
});

test('logs hash the IP instead of storing it', function () {
    logSearch('php', 3);

    $log = SearchLog::sole();
    expect($log->ip_hash)->toHaveLength(64)->not->toContain('10.0.0.1')
        ->and($log->results_count)->toBe(3)
        ->and($log->term)->toBe('php');
});

test('insights page renders for admins', function () {
    logSearch('cobol', 0);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin/insights?days=30')
        ->assertOk()
        ->assertSee('Queries with zero results')
        ->assertSee('cobol');
});
