<?php

namespace App\Models\Mongo;

use MongoDB\Laravel\Eloquent\Model;

/**
 * One imported item exactly as it arrived (pasted text or a JSON/CSV row),
 * plus what the parser made of it.
 *
 * @property string $status pending|processing|parsed|failed
 */
class RawImport extends Model
{
    public const STATUSES = ['pending', 'processing', 'parsed', 'failed'];

    protected $connection = 'mongodb';

    protected $table = 'raw_imports';

    protected $fillable = [
        'source', 'format', 'raw_text', 'row', 'raw_hash', 'default_company_id',
        'parsed', 'parse_method', 'job_post_id', 'status', 'error', 'attempts', 'imported_by', 'unknown_skills', 'ai_error',
    ];

    protected function casts(): array
    {
        return [
            'job_post_id' => 'integer',
            'default_company_id' => 'integer',
            'attempts' => 'integer',
        ];
    }

    public static function hashFor(string $raw): string
    {
        return hash('sha256', preg_replace('/\s+/u', ' ', trim($raw)));
    }

    public function title(): string
    {
        return $this->parsed['title'] ?? $this->row['title'] ?? strtok(trim((string) $this->raw_text), "\n") ?: '(untitled)';
    }
}
