<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class RemoveJobPostFromIndex implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [5, 30, 120];

    /** Takes the id, not the model: the row is already gone when this runs. */
    public function __construct(public int $jobPostId) {}

    public function handle(): void
    {
        // Phase 3 replaces this with the Elasticsearch delete call.
        Log::info('RemoveJobPostFromIndex: removed job post', ['id' => $this->jobPostId]);
    }
}
