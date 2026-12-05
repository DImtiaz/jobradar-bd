<?php

namespace App\Jobs;

use App\Models\JobPost;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class IndexJobPost implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Seconds between retries. */
    public array $backoff = [5, 30, 120];

    /** Collapse repeated saves of the same job while one is still waiting. */
    public int $uniqueFor = 60;

    public function __construct(public int $jobPostId) {}

    public function uniqueId(): string
    {
        return (string) $this->jobPostId;
    }

    public function handle(): void
    {
        $job = JobPost::with(['company', 'skills'])->find($this->jobPostId);

        // Deleted before the worker got to it: RemoveJobPostFromIndex handles that.
        if (! $job) {
            return;
        }

        // Phase 3 replaces this with the Elasticsearch call; the document shape is final.
        Log::info('IndexJobPost: indexed job post', [
            'id' => $job->id,
            'document' => $this->toDocument($job),
        ]);
    }

    /** The Elasticsearch document for a job post (mapping in jobradar-bd.md §4). */
    public static function toDocument(JobPost $job): array
    {
        return [
            'id' => $job->id,
            'title' => $job->title,
            'description' => $job->description,
            'company' => $job->company?->name,
            'location' => $job->location,
            'work_mode' => $job->work_mode,
            'job_type' => $job->job_type,
            'skills' => $job->skills->pluck('name')->values()->all(),
            'salary_min' => $job->salary_min,
            'salary_max' => $job->salary_max,
            'experience_min' => $job->experience_min,
            'source' => $job->source,
            'is_active' => $job->is_active,
            'posted_at' => $job->posted_at?->toDateString(),
        ];
    }
}
