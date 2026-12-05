<?php

namespace App\Services;

use Illuminate\Redis\Connections\Connection;

/** Popular search terms in a Redis sorted set (term => count). */
class TrendingSearches
{
    public const KEY = 'trending:searches';

    /** Keep the set small: trim to this many members now and then. */
    private const MAX_MEMBERS = 500;

    public function __construct(private Connection $redis) {}

    public static function normalize(string $q): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($q)));
    }

    public function record(string $q): void
    {
        $term = self::normalize($q);
        if ($term === '' || mb_strlen($term) > 100) {
            return;
        }

        $this->redis->zincrby(self::KEY, 1, $term);

        if (random_int(1, 50) === 1) {
            $this->redis->zremrangebyrank(self::KEY, 0, -(self::MAX_MEMBERS + 1));
        }
    }

    /** @return array<string, int> term => count, most popular first */
    public function top(int $limit = 10): array
    {
        $rows = $this->redis->zrevrange(self::KEY, 0, $limit - 1, ['withscores' => true]);

        return array_map('intval', $rows ?: []);
    }

    public function clear(): void
    {
        $this->redis->del(self::KEY);
    }
}
