<?php

use App\Models\Company;
use App\Models\JobPost;
use App\Models\Skill;
use App\Services\SearchService;
use Elastic\Elasticsearch\ClientBuilder;

/** Point search at a port where nothing listens, as if Elasticsearch were down. */
function elasticsearchDown(): void
{
    $client = ClientBuilder::create()->setHosts(['http://127.0.0.1:1'])->setRetries(0)->build();
    app()->instance(SearchService::class, new SearchService($client, 'job_posts_test', 15));
}

beforeEach(function () {
    $acme = Company::factory()->create(['name' => 'Acme Soft']);
    $laravel = Skill::firstOrCreate(['name' => 'Laravel'], ['category' => 'backend']);
    $react = Skill::firstOrCreate(['name' => 'React'], ['category' => 'frontend']);

    $this->remote = JobPost::factory()->for($acme)->create(['title' => 'Senior Laravel Developer', 'description' => 'Build APIs.', 'work_mode' => 'remote', 'salary_max' => 200000, 'posted_at' => now()->subDay()]);
    $this->remote->skills()->attach($laravel);
    $this->onsite = JobPost::factory()->create(['title' => 'Backend Engineer', 'description' => 'PHP and Laravel work.', 'work_mode' => 'onsite', 'salary_max' => 90000, 'posted_at' => now()]);
    $this->onsite->skills()->attach($laravel);
    $this->frontend = JobPost::factory()->create(['title' => 'Frontend Engineer', 'description' => 'UI work.', 'work_mode' => 'remote', 'salary_min' => null, 'salary_max' => null, 'posted_at' => now()]);
    $this->frontend->skills()->attach($react);
    JobPost::factory()->create(['title' => 'Closed Laravel Role', 'is_active' => false]);

    elasticsearchDown();
});

test('when Elasticsearch is down, search falls back to MySQL and says so', function () {
    $result = app(SearchService::class)->search('laravel');

    expect($result['degraded'])->toBeTrue()
        ->and(collect($result['hits'])->pluck('title')->all())->toBe(['Backend Engineer', 'Senior Laravel Developer'])  // newest first, inactive excluded
        ->and($result['facets']['work_mode'])->toEqual(['onsite' => 1, 'remote' => 1])
        ->and($result['facets']['skills'])->toEqual(['Laravel' => 2]);
});

test('the fallback matches every word across title, description, company and skills', function () {
    $search = app(SearchService::class);

    expect(collect($search->search('acme laravel')['hits'])->pluck('id')->all())->toBe([$this->remote->id])
        ->and($search->search('react')['total'])->toBe(1)
        ->and($search->search('nothing-like-this')['total'])->toBe(0)
        ->and($search->search('100%')['total'])->toBe(0);  // LIKE wildcards are escaped
});

test('the fallback applies filters and sorting', function () {
    $search = app(SearchService::class);

    expect(collect($search->search('', ['work_mode' => 'remote', 'skills' => ['Laravel']])['hits'])->pluck('id')->all())->toBe([$this->remote->id])
        ->and($search->search('', ['salary_min' => 100000])['total'])->toBe(1)
        ->and(collect($search->search('laravel', ['sort' => 'salary'])['hits'])->pluck('id')->first())->toBe($this->remote->id);
});

test('the search page and API keep working and show the notice', function () {
    $this->get('/search?q=laravel')->assertOk()
        ->assertSee('Search is running in basic mode')
        ->assertSee('Senior Laravel Developer');

    $this->getJson('/api/search?q=laravel')->assertOk()
        ->assertJsonPath('meta.degraded', true)
        ->assertJsonPath('meta.total', 2);
});
