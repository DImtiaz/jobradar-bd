<?php

namespace App\Providers;

use App\Services\JobIndexer;
use App\Services\JobParser;
use App\Services\SearchCache;
use App\Services\SearchService;
use App\Services\SkillExtractor;
use App\Services\TrendingSearches;
use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\ClientBuilder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Client::class, fn () => ClientBuilder::create()
            ->setHosts([config('elasticsearch.host')])
            // Fail fast when Elasticsearch is down so search can fall back to MySQL.
            ->setRetries(0)
            ->setHttpClientOptions(['connect_timeout' => 2, 'timeout' => 10])
            ->build());

        $this->app->singleton(JobIndexer::class, fn ($app) => new JobIndexer(
            $app->make(Client::class),
            config('elasticsearch.index'),
        ));

        $this->app->singleton(SearchService::class, fn ($app) => new SearchService(
            $app->make(Client::class),
            config('elasticsearch.index'),
            config('elasticsearch.per_page'),
            $app->make(SearchCache::class),
        ));

        // Not singletons: the queue worker is long-running and skills can be added meanwhile.
        $this->app->bind(SkillExtractor::class, fn () => SkillExtractor::fromDatabase());
        $this->app->bind(JobParser::class, fn ($app) => new JobParser($app->make(SkillExtractor::class)));

        $this->app->singleton(SearchCache::class, fn () => new SearchCache(Cache::store()));

        $this->app->singleton(TrendingSearches::class, fn () => new TrendingSearches(Redis::connection()));
    }

    public function boot(): void
    {
        // 60 requests a minute per IP, counted in the cache store (Redis).
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
    }
}
