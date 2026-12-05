<?php

use App\Models\Company;
use App\Models\JobPost;
use App\Models\Skill;
use App\Models\User;

function validJobPayload(array $overrides = []): array
{
    return array_merge([
        'company_id' => Company::factory()->create()->id,
        'title' => 'Senior Laravel Developer',
        'description' => 'Build things with Laravel.',
        'location' => 'Uttara, Dhaka',
        'work_mode' => 'hybrid',
        'job_type' => 'full_time',
        'salary_min' => 100000,
        'salary_max' => 200000,
        'currency' => 'BDT',
        'experience_min' => 5,
        'posted_at' => now()->toDateString(),
        'is_active' => '1',
    ], $overrides);
}

test('guests and non-admins cannot reach admin pages', function () {
    $this->get('/admin/jobs')->assertRedirect('/login');
    $this->actingAs(User::factory()->create())->get('/admin/jobs')->assertForbidden();
    $this->actingAs(User::factory()->create())->post('/admin/jobs', validJobPayload())->assertForbidden();
});

test('admin can create a job with skills', function () {
    $skills = Skill::factory()->count(2)->create();

    $this->actingAs(User::factory()->admin()->create())
        ->post('/admin/jobs', validJobPayload(['skills' => $skills->pluck('id')->all()]))
        ->assertRedirect('/admin/jobs');

    $job = JobPost::sole();
    expect($job->title)->toBe('Senior Laravel Developer')
        ->and($job->slug)->toBe('senior-laravel-developer')
        ->and($job->skills->pluck('id')->sort()->values()->all())->toBe($skills->pluck('id')->sort()->values()->all());
});

test('admin can edit a job and its skills', function () {
    $job = JobPost::factory()->create();
    $job->skills()->attach($old = Skill::factory()->create());
    $new = Skill::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->put("/admin/jobs/{$job->id}", validJobPayload(['company_id' => $job->company_id, 'title' => 'Renamed Job', 'skills' => [$new->id]]))
        ->assertRedirect('/admin/jobs');

    $job->refresh();
    expect($job->title)->toBe('Renamed Job')
        ->and($job->slug)->toBe('renamed-job')
        ->and($job->skills->pluck('id')->all())->toBe([$new->id]);
});

test('admin can delete a job', function () {
    $job = JobPost::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->delete("/admin/jobs/{$job->id}")
        ->assertRedirect('/admin/jobs');

    expect(JobPost::count())->toBe(0);
});

test('job validation rejects bad input', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->post('/admin/jobs', validJobPayload(['work_mode' => 'mars', 'salary_min' => 300000, 'salary_max' => 100000, 'title' => '']))
        ->assertSessionHasErrors(['work_mode', 'salary_max', 'title']);
});

test('admin can manage companies', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post('/admin/companies', ['name' => 'Padma Softworks', 'location' => 'Dhaka'])->assertRedirect('/admin/companies');
    $company = Company::sole();
    expect($company->slug)->toBe('padma-softworks');

    $this->actingAs($admin)->put("/admin/companies/{$company->id}", ['name' => 'Padma Soft'])->assertRedirect('/admin/companies');
    expect($company->fresh()->name)->toBe('Padma Soft');

    $this->actingAs($admin)->delete("/admin/companies/{$company->id}")->assertRedirect('/admin/companies');
    expect(Company::count())->toBe(0);
});

test('company with jobs cannot be deleted', function () {
    $job = JobPost::factory()->create();

    $this->actingAs(User::factory()->admin()->create())->delete("/admin/companies/{$job->company_id}");

    expect(Company::count())->toBe(1);
});
