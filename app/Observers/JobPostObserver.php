<?php

namespace App\Observers;

use App\Jobs\IndexJobPost;
use App\Jobs\RemoveJobPostFromIndex;
use App\Models\JobPost;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Keeps the search index in step with MySQL. The work happens on the Redis
 * queue, and only after the surrounding DB transaction commits, so the worker
 * always sees the final row (including the synced skills).
 */
class JobPostObserver implements ShouldHandleEventsAfterCommit
{
    public function saved(JobPost $jobPost): void
    {
        IndexJobPost::dispatch($jobPost->id);
    }

    public function deleted(JobPost $jobPost): void
    {
        RemoveJobPostFromIndex::dispatch($jobPost->id);
    }
}
