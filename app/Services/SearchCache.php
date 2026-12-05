<?php

namespace App\Services;

use Illuminate\Contracts\Cache\Repository;

/**
 * Versioned cache for search results. Every key embeds the current version, so
 * bumping the version orphans all cached searches at once (they expire by TTL).
 */
class SearchCache
{
    public const VERSION_KEY = 'search:version';

    public const TTL_SECONDS = 600;

    public function __construct(private Repository $cache) {}

    public function version(): int
    {
        return (int) $this->cache->get(self::VERSION_KEY, 1);
    }

    /** Call after the index changes (job indexed/removed, reindex). */
    public function bump(): int
    {
        if (! $this->cache->has(self::VERSION_KEY)) {
            $this->cache->forever(self::VERSION_KEY, 1);
        }

        return (int) $this->cache->increment(self::VERSION_KEY);
    }

    public function key(string $q, array $filters, int $page): string
    {
        ksort($filters);

        return 'search:'.$this->version().':'.md5(json_encode([mb_strtolower(trim($q)), $filters, $page]));
    }

    /**
     * @param  callable(): array  $compute
     * @return array{0: array, 1: bool} [result, cache hit]
     */
    public function remember(string $key, callable $compute): array
    {
        $cached = $this->cache->get($key);
        if (is_array($cached)) {
            return [$cached, true];
        }

        $result = $compute();
        $this->cache->put($key, $result, self::TTL_SECONDS);

        return [$result, false];
    }
}
