<?php

namespace App\Jobs;

use Elastic\Elasticsearch\Client;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Copies one search log into the Elasticsearch `search_logs` index for Kibana. */
class ShipSearchLog implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [5, 30];

    private static bool $indexReady = false;

    public function __construct(public array $document) {}

    public function handle(Client $client): void
    {
        $index = config('elasticsearch.search_log_index');
        self::ensureIndex($client, $index);

        $client->index(['index' => $index, 'body' => $this->document]);
    }

    public static function ensureIndex(Client $client, string $index): void
    {
        if (self::$indexReady) {
            return;
        }
        if (! $client->indices()->exists(['index' => $index])->asBool()) {
            $client->indices()->create([
                'index' => $index,
                'body' => [
                    'settings' => ['number_of_shards' => 1, 'number_of_replicas' => 0],
                    'mappings' => config('elasticsearch.search_log_mappings'),
                ],
            ]);
        }
        self::$indexReady = true;
    }
}
