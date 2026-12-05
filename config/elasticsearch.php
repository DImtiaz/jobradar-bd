<?php

return [
    'host' => env('ELASTICSEARCH_HOST', 'http://elasticsearch:9200'),

    'index' => env('ELASTICSEARCH_INDEX', 'job_posts'),

    'per_page' => 15,

    // Copy of search activity for the Kibana "What people search for" panel.
    'search_log_index' => env('ELASTICSEARCH_SEARCH_LOG_INDEX', 'search_logs'),

    'search_log_mappings' => [
        'properties' => [
            'term' => ['type' => 'keyword'],
            'query' => ['type' => 'text'],
            'results_count' => ['type' => 'integer'],
            'zero_results' => ['type' => 'boolean'],
            'cache_hit' => ['type' => 'boolean'],
            'took_ms' => ['type' => 'float'],
            'channel' => ['type' => 'keyword'],
            'work_mode' => ['type' => 'keyword'],
            'skills' => ['type' => 'keyword'],
            'created_at' => ['type' => 'date'],
        ],
    ],

    'index_settings' => [
        'number_of_shards' => 1,
        'number_of_replicas' => 0,
        'analysis' => [
            'analyzer' => [
                'job_text' => [
                    'type' => 'custom',
                    'tokenizer' => 'standard',
                    'filter' => ['lowercase', 'asciifolding'],
                ],
            ],
        ],
    ],

    'mappings' => [
        'properties' => [
            'id' => ['type' => 'integer'],
            'slug' => ['type' => 'keyword', 'index' => false],
            'title' => ['type' => 'text', 'analyzer' => 'job_text', 'fields' => ['keyword' => ['type' => 'keyword']]],
            'description' => ['type' => 'text', 'analyzer' => 'job_text'],
            'company' => ['type' => 'text', 'fields' => ['keyword' => ['type' => 'keyword']]],
            'location' => ['type' => 'text', 'fields' => ['keyword' => ['type' => 'keyword']]],
            'work_mode' => ['type' => 'keyword'],
            'job_type' => ['type' => 'keyword'],
            // keyword for filters/aggregations, .text so typo-tolerant search matches skill names
            'skills' => ['type' => 'keyword', 'fields' => ['text' => ['type' => 'text', 'analyzer' => 'job_text']]],
            'salary_min' => ['type' => 'integer'],
            'salary_max' => ['type' => 'integer'],
            'experience_min' => ['type' => 'integer'],
            'source' => ['type' => 'keyword'],
            'is_active' => ['type' => 'boolean'],
            'posted_at' => ['type' => 'date'],
        ],
    ],
];
