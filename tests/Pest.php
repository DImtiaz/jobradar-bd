<?php

use App\Models\JobPost;
use App\Models\Mongo\RawImport;
use App\Models\Mongo\SearchLog;
use App\Services\JobIndexer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    // Index jobs are faked by default so ordinary tests don't need Elasticsearch.
    ->beforeEach(fn () => Queue::fake())
    ->in('Feature');

/** Empty the MongoDB collections used by the app (test database only). Skips if MongoDB is down. */
function freshMongo(): void
{
    try {
        foreach ([RawImport::class, SearchLog::class] as $model) {
            $model::query()->delete();
        }
    } catch (Throwable $e) {
        test()->markTestSkipped('MongoDB not reachable: '.$e->getMessage());
    }
}

/**
 * Recreate the test index and index the given (or all active) job posts. Skips the
 * test when Elasticsearch is not reachable.
 */
function freshSearchIndex(?Collection $jobs = null): JobIndexer
{
    $indexer = app(JobIndexer::class);

    try {
        $indexer->create(fresh: true);
    } catch (Throwable $e) {
        test()->markTestSkipped('Elasticsearch not reachable: '.$e->getMessage());
    }

    $jobs ??= JobPost::active()->get();
    $indexer->bulk((new Illuminate\Database\Eloquent\Collection($jobs->all()))->load(['company', 'skills']), refresh: true);

    return $indexer;
}

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}
