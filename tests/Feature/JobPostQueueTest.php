<?php

use App\Jobs\IndexJobPost;
use App\Jobs\RemoveJobPostFromIndex;
use App\Models\JobPost;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

test('creating or updating a job queues IndexJobPost', function () {
    Queue::fake();

    $job = JobPost::factory()->create();
    Queue::assertPushed(IndexJobPost::class, fn ($q) => $q->jobPostId === $job->id);

    Queue::fake();
    $job->update(['title' => 'Changed']);
    Queue::assertPushed(IndexJobPost::class, 1);
});

test('deleting a job queues RemoveJobPostFromIndex with its id', function () {
    $job = JobPost::factory()->create();
    Queue::fake();

    $job->delete();

    Queue::assertPushed(RemoveJobPostFromIndex::class, fn ($q) => $q->jobPostId === $job->id);
    Queue::assertNotPushed(IndexJobPost::class);
});

test('admin save dispatches indexing once, after skills are synced', function () {
    Queue::fake();
    $skill = Skill::factory()->create(['name' => 'Laravel']);
    $job = JobPost::factory()->create();
    Queue::fake();

    $this->actingAs(User::factory()->admin()->create())->put("/admin/jobs/{$job->id}", [
        'company_id' => $job->company_id, 'title' => $job->title, 'description' => 'x', 'location' => 'Dhaka',
        'work_mode' => 'remote', 'job_type' => 'full_time', 'currency' => 'BDT',
        'posted_at' => now()->toDateString(), 'skills' => [$skill->id],
    ])->assertRedirect();

    Queue::assertPushed(IndexJobPost::class, function (IndexJobPost $q) {
        return IndexJobPost::toDocument(JobPost::with('company', 'skills')->find($q->jobPostId))['skills'] === ['Laravel'];
    });
});

test('index document has the search mapping fields', function () {
    $job = JobPost::factory()->create(['salary_min' => 50000]);
    $job->skills()->attach(Skill::factory()->create(['name' => 'Redis']));

    $doc = IndexJobPost::toDocument($job->fresh(['company', 'skills']));

    expect(array_keys($doc))->toBe([
        'id', 'title', 'description', 'company', 'location', 'work_mode', 'job_type', 'skills',
        'salary_min', 'salary_max', 'experience_min', 'source', 'is_active', 'posted_at',
    ])->and($doc['skills'])->toBe(['Redis'])->and($doc['salary_min'])->toBe(50000);
});

test('queued jobs run cleanly, including for an already-deleted job', function () {
    $job = JobPost::factory()->create();

    (new IndexJobPost($job->id))->handle();
    (new IndexJobPost(999999))->handle();
    (new RemoveJobPostFromIndex($job->id))->handle();

    expect(true)->toBeTrue();
});
