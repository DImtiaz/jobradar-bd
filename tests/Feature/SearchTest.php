<?php

use App\Models\Company;
use App\Models\JobPost;
use App\Models\Skill;
use App\Services\SearchService;

/** Small fixed dataset covering every filter. */
function seedSearchJobs(): void
{
    $skills = collect(['PHP', 'Laravel', 'Redis', 'React', 'Python'])
        ->mapWithKeys(fn ($n) => [$n => Skill::factory()->create(['name' => $n])]);
    $acme = Company::factory()->create(['name' => 'Acme Soft']);

    $make = function (string $title, array $skillNames, array $attrs = []) use ($skills, $acme) {
        $job = JobPost::factory()->for($acme)->create(array_merge([
            'title' => $title, 'description' => "Work on {$title} things.", 'location' => 'Dhaka',
            'work_mode' => 'onsite', 'job_type' => 'full_time', 'salary_min' => 50000, 'salary_max' => 90000,
            'posted_at' => now()->subDays(5),
        ], $attrs));
        $job->skills()->attach($skills->only($skillNames)->pluck('id'));
    };

    $make('Senior Laravel Developer', ['PHP', 'Laravel', 'Redis'], ['work_mode' => 'remote', 'salary_min' => 150000, 'salary_max' => 250000, 'posted_at' => now()->subDays(1)]);
    $make('Laravel Developer', ['PHP', 'Laravel'], ['location' => 'Sylhet']);
    $make('PHP Backend Engineer', ['PHP', 'Redis'], ['work_mode' => 'hybrid', 'job_type' => 'contract']);
    $make('React Frontend Developer', ['React'], ['work_mode' => 'remote', 'salary_min' => null, 'salary_max' => null]);
    $make('Python Data Engineer', ['Python'], ['salary_min' => 200000, 'salary_max' => 300000, 'posted_at' => now()->subDays(30)]);
    $make('Hidden Laravel Role', ['Laravel'], ['is_active' => false]);

    freshSearchIndex();
}

function searchFor(string $q = '', array $filters = [], int $page = 1): array
{
    return app(SearchService::class)->search($q, $filters, $page);
}

function titles(array $result): array
{
    return array_column($result['hits'], 'title');
}

beforeEach(fn () => seedSearchJobs());

test('typo "larvel" still finds Laravel jobs, and inactive jobs never show', function () {
    $r = searchFor('larvel');

    expect(titles($r))->toContain('Senior Laravel Developer', 'Laravel Developer')
        ->not->toContain('Hidden Laravel Role', 'React Frontend Developer');
});

test('matches are highlighted in the title', function () {
    $hit = collect(searchFor('laravel')['hits'])->firstWhere('title', 'Laravel Developer');

    expect($hit['highlight']['title'])->toBe('<mark>Laravel</mark> Developer');
});

test('skills filter is AND-ed and combines with other filters', function () {
    expect(titles(searchFor('', ['skills' => ['PHP', 'Redis']])))
        ->toEqualCanonicalizing(['Senior Laravel Developer', 'PHP Backend Engineer']);

    expect(titles(searchFor('', ['skills' => ['PHP'], 'work_mode' => 'remote'])))->toBe(['Senior Laravel Developer']);
    expect(titles(searchFor('', ['job_type' => 'contract'])))->toBe(['PHP Backend Engineer']);
    expect(titles(searchFor('', ['location' => 'Sylhet'])))->toBe(['Laravel Developer']);
});

test('salary range keeps overlapping jobs and drops jobs without a salary', function () {
    expect(titles(searchFor('', ['salary_min' => 140000])))
        ->toEqualCanonicalizing(['Senior Laravel Developer', 'Python Data Engineer']);

    expect(titles(searchFor('', ['salary_max' => 60000])))
        ->toEqualCanonicalizing(['Laravel Developer', 'PHP Backend Engineer']);
});

test('facet counts reflect the other active filters', function () {
    $r = searchFor('', ['work_mode' => 'remote']);

    // work_mode ignores its own selection, so every option keeps its count
    expect($r['facets']['work_mode'])->toBe(['onsite' => 2, 'remote' => 2, 'hybrid' => 1]);
    // skills counts are within the remote results
    expect($r['facets']['skills'])->toEqualCanonicalizing(['PHP' => 1, 'Laravel' => 1, 'Redis' => 1, 'React' => 1]);
    expect($r['total'])->toBe(2);
});

test('sorts by newest and by salary', function () {
    expect(titles(searchFor('', ['sort' => 'newest']))[0])->toBe('Senior Laravel Developer');
    expect(titles(searchFor('', ['sort' => 'salary'])))->toBe([
        'Python Data Engineer', 'Senior Laravel Developer', 'Laravel Developer', 'PHP Backend Engineer', 'React Frontend Developer',
    ]);
});

test('normalizeFilters drops junk and unknown values', function () {
    expect(SearchService::normalizeFilters([
        'skills' => ['Redis', ' PHP ', '', 'Redis'], 'work_mode' => 'mars', 'job_type' => 'contract',
        'salary_min' => '-5', 'salary_max' => '90000', 'sort' => 'bogus', 'location' => '  ',
    ]))->toBe(['skills' => ['PHP', 'Redis'], 'job_type' => 'contract', 'salary_max' => 90000]);
});

test('search page renders results with filter counts', function () {
    $this->get('/search?q=larvel&skills[]=Redis')
        ->assertOk()
        ->assertSee('Senior <mark>Laravel</mark> Developer', false)
        ->assertDontSee('Laravel Developer</a>', false)
        ->assertViewHas('result', fn ($r) => $r['total'] === 1);
});

test('JSON API returns hits, meta and facets', function () {
    $this->getJson('/api/search?q=laravel&work_mode=remote')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.title', 'Senior Laravel Developer')
        ->assertJsonPath('data.0.url', route('jobs.show', JobPost::where('title', 'Senior Laravel Developer')->value('slug')))
        ->assertJsonPath('facets.work_mode.onsite', 1)
        ->assertJsonStructure(['meta' => ['total', 'page', 'per_page', 'last_page', 'sort', 'took_ms'], 'data', 'facets' => ['skills', 'work_mode', 'job_type', 'location']]);
});

test('API validates input', function () {
    $this->getJson('/api/search?page=0')->assertUnprocessable();
});

test('reindex command indexes all active jobs', function () {
    $this->artisan('jobs:reindex --fresh')->expectsOutputToContain('Indexed 5 job posts')->assertSuccessful();
});
