<?php

namespace App\Jobs;

use App\Models\Mongo\RawImport;
use App\Services\JobImporter;
use App\Services\JobParser;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProcessImport implements ShouldQueue
{
    use Queueable;

    /** Retries are for infrastructure errors; bad data fails at once. */
    public int $tries = 3;

    public array $backoff = [5, 30, 120];

    public function __construct(public string $rawImportId) {}

    public function handle(JobParser $parser, JobImporter $importer): void
    {
        $raw = RawImport::find($this->rawImportId);
        if (! $raw || $raw->status === 'parsed') {
            return;
        }

        $raw->update(['status' => 'processing', 'attempts' => ($raw->attempts ?? 0) + 1]);

        // Second guard against duplicates (two identical items queued close together).
        $original = RawImport::where('raw_hash', $raw->raw_hash)->where('status', 'parsed')->where('_id', '!=', $raw->id)->first();
        if ($original) {
            $raw->update(['status' => 'failed', 'error' => "Duplicate of an earlier import (job #{$original->job_post_id})."]);

            return;
        }

        $parsed = $raw->row ? $parser->fromRow($raw->row) : $parser->fromText((string) $raw->raw_text);
        $raw->update(['parsed' => $parsed, 'parse_method' => $raw->row ? 'structured' : 'rules']);

        try {
            $result = $importer->import($parsed, $raw->default_company_id, $raw->source ?: 'import');
        } catch (ValidationException $e) {
            $raw->update(['status' => 'failed', 'error' => collect($e->errors())->flatten()->implode(' ')]);

            return;
        }

        $raw->update([
            'status' => 'parsed',
            'job_post_id' => $result['job']->id,
            'error' => null,
            'unknown_skills' => $result['unknown_skills'],
        ]);
    }

    public function failed(Throwable $e): void
    {
        RawImport::where('_id', $this->rawImportId)->update(['status' => 'failed', 'error' => $e->getMessage()]);
    }
}
