<?php

namespace App\Services;

use App\Jobs\ShipSearchLog;
use App\Models\Mongo\SearchLog;
use Illuminate\Support\Carbon;
use MongoDB\BSON\UTCDateTime;
use Throwable;

/** Writes search logs to MongoDB and reads them back with aggregation pipelines. */
class SearchInsights
{
    public function log(string $q, array $filters, int $page, array $result, ?int $userId, ?string $ip, string $channel): void
    {
        try {
            SearchLog::create([
                'query' => $q,
                'term' => TrendingSearches::normalize($q),
                'filters' => (object) $filters,
                'page' => $page,
                'results_count' => $result['total'],
                'cache_hit' => $result['cache_hit'],
                'took_ms' => $result['time_ms'],
                'user_id' => $userId,
                // Salted with the app key so the hash can't be reversed by brute-forcing IPv4 space.
                'ip_hash' => $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null,
                'channel' => $channel,
            ]);
        } catch (Throwable $e) {
            // Logging must never break search.
            report($e);
        }

        try {
            ShipSearchLog::dispatch([
                'term' => TrendingSearches::normalize($q),
                'query' => $q,
                'results_count' => $result['total'],
                'zero_results' => $result['total'] === 0,
                'cache_hit' => $result['cache_hit'],
                'took_ms' => $result['time_ms'],
                'channel' => $channel,
                'work_mode' => $filters['work_mode'] ?? null,
                'skills' => $filters['skills'] ?? [],
                'created_at' => now()->toIso8601String(),
            ]);
        } catch (Throwable $e) {
            // Logging must never break search.
            report($e);
        }
    }

    /** @return list<array{term: string, count: int, avg_results: float, last_seen: Carbon}> */
    public function topQueries(Carbon $since, int $limit = 20): array
    {
        return $this->aggregate([
            ['$match' => ['created_at' => ['$gte' => new UTCDateTime($since)], 'term' => ['$ne' => '']]],
            ['$group' => [
                '_id' => '$term',
                'count' => ['$sum' => 1],
                'avg_results' => ['$avg' => '$results_count'],
                'last_seen' => ['$max' => '$created_at'],
            ]],
            ['$sort' => ['count' => -1, '_id' => 1]],
            ['$limit' => $limit],
        ]);
    }

    /** Queries that found nothing: a list of jobs people want but we don't have. */
    public function zeroResultQueries(Carbon $since, int $limit = 20): array
    {
        return $this->aggregate([
            ['$match' => ['created_at' => ['$gte' => new UTCDateTime($since)], 'term' => ['$ne' => ''], 'results_count' => 0]],
            ['$group' => [
                '_id' => '$term',
                'count' => ['$sum' => 1],
                'avg_results' => ['$avg' => '$results_count'],
                'last_seen' => ['$max' => '$created_at'],
            ]],
            ['$sort' => ['count' => -1, 'last_seen' => -1]],
            ['$limit' => $limit],
        ]);
    }

    /** @return array{searches: int, cache_hits: int, hit_rate: ?float, avg_ms: ?float, zero_results: int} */
    public function summary(Carbon $since): array
    {
        $row = SearchLog::raw(fn ($c) => $c->aggregate([
            ['$match' => ['created_at' => ['$gte' => new UTCDateTime($since)]]],
            ['$group' => [
                '_id' => null,
                'searches' => ['$sum' => 1],
                'cache_hits' => ['$sum' => ['$cond' => ['$cache_hit', 1, 0]]],
                'zero_results' => ['$sum' => ['$cond' => [['$eq' => ['$results_count', 0]], 1, 0]]],
                'avg_ms' => ['$avg' => '$took_ms'],
            ]],
        ]))->first();

        $searches = (int) ($row->searches ?? 0);

        return [
            'searches' => $searches,
            'cache_hits' => (int) ($row->cache_hits ?? 0),
            'hit_rate' => $searches ? round($row->cache_hits / $searches * 100, 1) : null,
            'avg_ms' => $searches ? round($row->avg_ms, 1) : null,
            'zero_results' => (int) ($row->zero_results ?? 0),
        ];
    }

    private function aggregate(array $pipeline): array
    {
        return collect(SearchLog::raw(fn ($c) => $c->aggregate($pipeline)))
            ->map(fn ($row) => [
                'term' => $row->_id,
                'count' => (int) $row->count,
                'avg_results' => round((float) $row->avg_results, 1),
                'last_seen' => Carbon::instance($row->last_seen->toDateTime()),
            ])->values()->all();
    }
}
