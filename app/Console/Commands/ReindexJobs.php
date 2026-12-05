<?php

namespace App\Console\Commands;

use App\Models\JobPost;
use App\Services\JobIndexer;
use App\Services\SearchCache;
use Illuminate\Console\Command;

class ReindexJobs extends Command
{
    protected $signature = 'jobs:reindex {--fresh : Recreate the index before indexing}';

    protected $description = 'Bulk-index all active job posts into Elasticsearch';

    public function handle(JobIndexer $indexer, SearchCache $cache): int
    {
        if ($this->option('fresh')) {
            $indexer->create(fresh: true);
        } elseif (! $indexer->exists()) {
            $indexer->create();
            $this->line("Created missing index [{$indexer->index()}].");
        }

        $query = JobPost::active()->with(['company', 'skills']);
        $bar = $this->output->createProgressBar($query->count());
        $total = 0;

        $query->chunkById(500, function ($jobs) use ($indexer, $bar, &$total) {
            $total += $indexer->bulk($jobs);
            $bar->advance($jobs->count());
        });

        $indexer->refresh();
        $cache->bump();
        $bar->finish();
        $this->newLine();
        $this->info("Indexed {$total} job posts into [{$indexer->index()}].");

        return self::SUCCESS;
    }
}
