<?php

namespace App\Jobs;

use App\Models\JobPost;
use App\Services\JobIndexer;
use App\Services\SearchCache;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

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

    public function handle(JobIndexer $indexer, SearchCache $cache): void
    {
        $job = JobPost::with(['company', 'skills'])->find($this->jobPostId);

        // Deleted before the worker got to it: RemoveJobPostFromIndex handles that.
        if (! $job) {
            return;
        }

        // Inactive jobs are kept out of the index entirely.
        $job->is_active ? $indexer->upsert($job, refresh: true) : $indexer->delete($job->id, refresh: true);

        // Only now is the change searchable, so only now drop cached results.
        $cache->bump();
    }
}
