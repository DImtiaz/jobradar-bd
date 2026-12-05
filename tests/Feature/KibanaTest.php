<?php

use App\Jobs\ShipSearchLog;
use App\Services\SearchInsights;
use Elastic\Elasticsearch\Client;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

test('the exported dashboard file holds the data views, all panels and the dashboard', function () {
    $objects = collect(file(base_path('kibana/dashboard.ndjson'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES))
        ->map(fn ($line) => json_decode($line, true));

    expect($objects->pluck('id', 'type')->has(['index-pattern', 'lens', 'dashboard']))->toBeTrue();

    $dashboard = $objects->firstWhere('type', 'dashboard');
    expect($dashboard['attributes']['title'])->toBe('Bangladesh Tech Job Market');

    $titles = $objects->where('type', 'lens')->pluck('attributes.title')->all();
    expect($titles)->toContain(
        'Top 15 skills in demand', 'Average max salary by skill (BDT / month)', 'Jobs posted per week',
        'Remote vs on-site vs hybrid', 'Jobs by location', 'What people search for',
    );

    // Every panel the dashboard references is in the file.
    $ids = $objects->pluck('id')->all();
    foreach ($dashboard['references'] as $ref) {
        expect($ids)->toContain($ref['id']);
    }
});

test('kibana:import posts the file to the saved objects API and creates the search_logs index', function () {
    Http::fake(['kibana.test/*' => Http::response(['success' => true, 'successCount' => 10])]);

    $this->artisan('kibana:import')->expectsOutputToContain('Imported 10 saved objects')->assertSuccessful();

    Http::assertSent(fn (Request $request) => $request->url() === 'http://kibana.test/api/saved_objects/_import?overwrite=true'
        && $request->hasHeader('kbn-xsrf', 'true')
        && str_contains($request->body(), 'Bangladesh Tech Job Market'));

    expect(app(Client::class)->indices()->exists(['index' => 'search_logs_test'])->asBool())->toBeTrue();
});

test('kibana:import reports a failed import', function () {
    Http::fake(['kibana.test/*' => Http::response(['success' => false, 'errors' => ['boom']], 200)]);

    $this->artisan('kibana:import')->expectsOutputToContain('Kibana import failed')->assertFailed();
});

test('each search also queues a copy for the search_logs index', function () {
    freshMongo();
    Queue::fake();

    app(SearchInsights::class)->log('Laravel', ['work_mode' => 'remote'], 1, ['total' => 0, 'cache_hit' => false, 'time_ms' => 5.0], null, '1.2.3.4', 'api');

    Queue::assertPushed(ShipSearchLog::class, fn ($job) => $job->document['term'] === 'laravel'
        && $job->document['zero_results'] === true
        && $job->document['work_mode'] === 'remote'
        && ! array_key_exists('ip_hash', $job->document));
});
