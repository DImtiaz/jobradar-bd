<?php

namespace App\Console\Commands;

use App\Services\JobIndexer;
use App\Services\SearchCache;
use Illuminate\Console\Command;

class CreateSearchIndex extends Command
{
    protected $signature = 'search:create-index {--fresh : Delete and recreate the index if it exists}';

    protected $description = 'Create the Elasticsearch job_posts index with its mapping';

    public function handle(JobIndexer $indexer, SearchCache $cache): int
    {
        if ($indexer->create($this->option('fresh'))) {
            $cache->bump();
            $this->info("Index [{$indexer->index()}] created.");
        } else {
            $this->warn("Index [{$indexer->index()}] already exists. Use --fresh to recreate it.");
        }

        return self::SUCCESS;
    }
}
