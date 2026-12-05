<?php

namespace App\Models\Mongo;

use MongoDB\Laravel\Eloquent\Model;

/** One document per search (page or API). Written once, never updated. */
class SearchLog extends Model
{
    public const UPDATED_AT = null;

    protected $connection = 'mongodb';

    protected $table = 'search_logs';

    protected $fillable = [
        'query', 'term', 'filters', 'page', 'results_count', 'cache_hit', 'took_ms',
        'user_id', 'ip_hash', 'channel',
    ];

    protected function casts(): array
    {
        return [
            'results_count' => 'integer',
            'cache_hit' => 'boolean',
            'took_ms' => 'float',
            'user_id' => 'integer',
            'page' => 'integer',
        ];
    }
}
