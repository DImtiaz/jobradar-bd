<?php

use App\Services\SearchCache;
use App\Services\TrendingSearches;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;

function arrayCache(): SearchCache
{
    return new SearchCache(new Repository(new ArrayStore));
}

test('cache key ignores filter order, case and surrounding spaces', function () {
    $cache = arrayCache();

    expect($cache->key(' Laravel ', ['work_mode' => 'remote', 'skills' => ['PHP']], 1))
        ->toBe($cache->key('laravel', ['skills' => ['PHP'], 'work_mode' => 'remote'], 1))
        ->not->toBe($cache->key('laravel', ['skills' => ['PHP'], 'work_mode' => 'remote'], 2))
        ->toStartWith('search:1:');
});

test('bumping the version changes every key', function () {
    $cache = arrayCache();
    $before = $cache->key('php', [], 1);

    expect($cache->bump())->toBe(2)
        ->and($cache->key('php', [], 1))->not->toBe($before)->toStartWith('search:2:');
});

test('remember reports hits and misses', function () {
    $cache = arrayCache();
    $calls = 0;
    $compute = function () use (&$calls) {
        $calls++;

        return ['total' => 3];
    };

    expect($cache->remember('k', $compute))->toBe([['total' => 3], false])
        ->and($cache->remember('k', $compute))->toBe([['total' => 3], true])
        ->and($calls)->toBe(1);
});

test('trending terms are normalized', function () {
    expect(TrendingSearches::normalize("  Laravel   REMOTE \n"))->toBe('laravel remote');
});
