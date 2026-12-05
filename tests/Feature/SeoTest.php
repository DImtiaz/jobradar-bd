<?php

use App\Models\Company;
use App\Models\JobPost;
use App\Models\User;

test('job pages use clean slug URLs with their own title, description and canonical link', function () {
    // A name with characters HTML escapes, to catch double escaping.
    $company = Company::factory()->create(['name' => "O'Reilly & Sons"]);
    $job = JobPost::factory()->for($company)->create(['title' => 'Senior Laravel Developer', 'description' => str_repeat('Build great APIs. ', 30)]);

    expect(route('jobs.show', $job))->toEndWith('/jobs/senior-laravel-developer');

    $html = $this->get('/jobs/senior-laravel-developer')->assertOk()->getContent();
    expect($html)->toContain('<title>Senior Laravel Developer at O&#039;Reilly &amp; Sons · ')
        ->toContain('content="Senior Laravel Developer at O&#039;Reilly &amp; Sons, ')
        ->toContain('<link rel="canonical" href="'.url('/jobs/senior-laravel-developer').'">')
        ->not->toContain('name="robots"');
    preg_match('/<meta name="description" content="([^"]*)"/', $html, $m);
    expect($m[1])->toStartWith('Senior Laravel Developer at')->and(mb_strlen(html_entity_decode($m[1])))->toBeLessThanOrEqual(163);
});

test('public pages have descriptions; private pages are noindex', function () {
    $this->get('/jobs')->assertSee('<meta name="description" content="Latest software and tech job openings', false);
    $this->get('/login')->assertSee('<meta name="robots" content="noindex">', false);

    $this->actingAs(User::factory()->create())->get('/saved-searches')->assertSee('<meta name="robots" content="noindex">', false);
});
