<?php

use App\Models\Company;
use App\Models\JobPost;
use App\Models\Skill;
use App\Models\User;

test('database seeder builds a full demo dataset', function () {
    $this->seed();

    expect(Skill::count())->toBeGreaterThanOrEqual(40)
        ->and(Company::count())->toBeGreaterThanOrEqual(10)
        ->and(JobPost::count())->toBeGreaterThanOrEqual(50)
        ->and(User::where('is_admin', true)->exists())->toBeTrue()
        ->and(JobPost::has('skills')->count())->toBe(JobPost::count());
});
