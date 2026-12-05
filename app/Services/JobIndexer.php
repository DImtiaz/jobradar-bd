<?php

namespace App\Services;

use App\Models\JobPost;
use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\Exception\ClientResponseException;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Writes job posts into the Elasticsearch index. Reads live in SearchService.
 */
class JobIndexer
{
    public function __construct(private Client $client, private string $index) {}

    public function index(): string
    {
        return $this->index;
    }

    public function exists(): bool
    {
        return $this->client->indices()->exists(['index' => $this->index])->asBool();
    }

    /** Creates the index with the configured mapping. Returns false if it already existed. */
    public function create(bool $fresh = false): bool
    {
        if ($this->exists()) {
            if (! $fresh) {
                return false;
            }
            $this->client->indices()->delete(['index' => $this->index]);
        }

        $this->client->indices()->create([
            'index' => $this->index,
            'body' => [
                'settings' => config('elasticsearch.index_settings'),
                'mappings' => config('elasticsearch.mappings'),
            ],
        ]);

        return true;
    }

    public function drop(): void
    {
        if ($this->exists()) {
            $this->client->indices()->delete(['index' => $this->index]);
        }
    }

    public function upsert(JobPost $job, bool $refresh = false): void
    {
        $this->client->index([
            'index' => $this->index,
            'id' => (string) $job->id,
            'body' => self::toDocument($job),
            'refresh' => $refresh ? 'true' : 'false',
        ]);
    }

    public function delete(int $id, bool $refresh = false): void
    {
        try {
            $this->client->delete(['index' => $this->index, 'id' => (string) $id, 'refresh' => $refresh ? 'true' : 'false']);
        } catch (ClientResponseException $e) {
            if ($e->getCode() !== 404) {
                throw $e;
            }
        }
    }

    /** @param  Collection<int, JobPost>  $jobs */
    public function bulk(Collection $jobs, bool $refresh = false): int
    {
        if ($jobs->isEmpty()) {
            return 0;
        }

        $body = [];
        foreach ($jobs as $job) {
            $body[] = ['index' => ['_index' => $this->index, '_id' => (string) $job->id]];
            $body[] = self::toDocument($job);
        }

        $response = $this->client->bulk(['body' => $body, 'refresh' => $refresh ? 'true' : 'false'])->asArray();

        if ($response['errors'] ?? false) {
            $first = collect($response['items'])->pluck('index.error')->filter()->first();
            throw new RuntimeException('Bulk indexing failed: '.json_encode($first));
        }

        return $jobs->count();
    }

    public function refresh(): void
    {
        $this->client->indices()->refresh(['index' => $this->index]);
    }

    /** The Elasticsearch document for a job post (mapping in config/elasticsearch.php). */
    public static function toDocument(JobPost $job): array
    {
        return [
            'id' => $job->id,
            'slug' => $job->slug,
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
