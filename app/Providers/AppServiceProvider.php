<?php

namespace App\Providers;

use App\Services\JobIndexer;
use App\Services\SearchService;
use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\ClientBuilder;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Client::class, fn () => ClientBuilder::create()
            ->setHosts([config('elasticsearch.host')])
            ->build());

        $this->app->singleton(JobIndexer::class, fn ($app) => new JobIndexer(
            $app->make(Client::class),
            config('elasticsearch.index'),
        ));

        $this->app->singleton(SearchService::class, fn ($app) => new SearchService(
            $app->make(Client::class),
            config('elasticsearch.index'),
            config('elasticsearch.per_page'),
        ));
    }

    public function boot(): void
    {
        //
    }
}
