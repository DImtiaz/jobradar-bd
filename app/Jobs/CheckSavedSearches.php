<?php

namespace App\Jobs;

use App\Mail\NewMatchingJobs;
use App\Models\JobPost;
use App\Models\SavedSearch;
use App\Services\SearchService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Hourly: for each saved search with alerts on, email the jobs added since the last check
 * that match its query and filters.
 */
class CheckSavedSearches implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Jobs are indexed through the queue; leave them this long to reach Elasticsearch. */
    public const INDEX_GRACE_SECONDS = 120;

    /** Must stay below the Redis queue retry_after (600 s), or a slow run could be handed to a second worker. */
    public int $timeout = 540;

    public int $uniqueFor = 3600;

    public function handle(SearchService $search): void
    {
        // Everything added up to this moment is considered in this run, and only this run.
        $until = now()->subSeconds(self::INDEX_GRACE_SECONDS);

        SavedSearch::where('notify', true)->with('user')->chunkById(200, function ($savedSearches) use ($search, $until) {
            foreach ($savedSearches as $saved) {
                try {
                    $this->check($saved, $search, $until);
                } catch (Throwable $e) {
                    // One broken search (or a mail hiccup) must not stop the others; it is retried next hour.
                    report($e);
                }
            }
        });
    }

    private function check(SavedSearch $saved, SearchService $search, Carbon $until): void
    {
        $since = $saved->last_notified_at ?? $saved->created_at;
        if ($since >= $until) {
            return;
        }

        $candidateIds = JobPost::active()
            ->where('created_at', '>', $since)
            ->where('created_at', '<=', $until)
            ->pluck('id')->all();

        $matchingIds = $search->matchingIds($saved->query, $saved->matchFilters(), $candidateIds);

        if ($matchingIds !== [] && $saved->user) {
            $jobs = JobPost::with('company')->whereIn('id', $matchingIds)->latest('posted_at')->latest('id')->get();
            Mail::to($saved->user)->send(new NewMatchingJobs($saved, $jobs));
        }

        // Advance the window even when nothing matched, so the same jobs aren't checked again.
        $saved->forceFill(['last_notified_at' => $until])->save();
    }
}
