<?php

namespace App\Jobs;

use App\Services\JobIndexer;
use App\Services\SearchCache;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RemoveJobPostFromIndex implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [5, 30, 120];

    /** Takes the id, not the model: the row is already gone when this runs. */
    public function __construct(public int $jobPostId) {}

    public function handle(JobIndexer $indexer, SearchCache $cache): void
    {
        $indexer->delete($this->jobPostId, refresh: true);
        $cache->bump();
    }
}
