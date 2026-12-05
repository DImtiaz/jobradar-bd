<?php

use App\Models\JobPost;
use App\Models\Skill;

test('home redirects to job list', function () {
    $this->get('/')->assertRedirect('/jobs');
});

test('job list shows active jobs newest first and hides inactive ones', function () {
    $old = JobPost::factory()->create(['title' => 'Old Laravel Role', 'posted_at' => now()->subDays(10)]);
    $new = JobPost::factory()->create(['title' => 'New React Role', 'posted_at' => now()]);
    JobPost::factory()->inactive()->create(['title' => 'Hidden Role']);

    $this->get('/jobs')
        ->assertOk()
        ->assertSeeInOrder([$new->title, $old->title])
        ->assertDontSee('Hidden Role');
});

test('job list is paginated', function () {
    JobPost::factory()->count(20)->create();

    $this->get('/jobs')->assertOk()->assertViewHas('jobs', fn ($jobs) => $jobs->count() === 15 && $jobs->total() === 20);
});

test('job detail page shows the job with company and skills', function () {
    $job = JobPost::factory()->create();
    $job->skills()->attach(Skill::factory()->create(['name' => 'Elasticsearch']));

    $this->get("/jobs/{$job->slug}")
        ->assertOk()
        ->assertSee($job->title)
        ->assertSee($job->company->name)
        ->assertSee('Elasticsearch');
});

test('inactive job detail is 404 for the public', function () {
    $job = JobPost::factory()->inactive()->create();

    $this->get("/jobs/{$job->slug}")->assertNotFound();
});

test('slugs are unique for duplicate titles', function () {
    $a = JobPost::factory()->create(['title' => 'PHP Developer']);
    $b = JobPost::factory()->create(['title' => 'PHP Developer']);

    expect($a->slug)->toBe('php-developer')->and($b->slug)->toBe('php-developer-2');
});
