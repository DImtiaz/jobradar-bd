<?php

namespace App\Console\Commands;

use App\Jobs\ShipSearchLog;
use Elastic\Elasticsearch\Client;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class ImportKibanaDashboard extends Command
{
    protected $signature = 'kibana:import {--file=kibana/dashboard.ndjson : Saved objects export to import}';

    protected $description = 'Import the "Bangladesh Tech Job Market" dashboard (data views + visualizations) into Kibana';

    public function handle(Client $elasticsearch): int
    {
        $file = base_path($this->option('file'));
        if (! is_file($file)) {
            $this->error("File not found: {$file}");

            return self::FAILURE;
        }

        // The search panels read the search_logs index; create it so they don't error before the first search.
        ShipSearchLog::ensureIndex($elasticsearch, config('elasticsearch.search_log_index'));

        $host = rtrim(config('services.kibana.host'), '/');
        $response = Http::withHeaders(['kbn-xsrf' => 'true'])
            ->timeout(60)
            ->attach('file', file_get_contents($file), 'dashboard.ndjson')
            ->post("{$host}/api/saved_objects/_import?overwrite=true");

        if (! $response->successful() || ! $response->json('success')) {
            $this->error('Kibana import failed: '.$response->body());

            return self::FAILURE;
        }

        $this->info("Imported {$response->json('successCount')} saved objects into Kibana.");
        $this->line('Dashboard: http://localhost:5601/app/dashboards#/view/jobradar-bd-market');

        return self::SUCCESS;
    }
}
