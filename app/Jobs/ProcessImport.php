<?php

namespace App\Jobs;

use App\Models\Mongo\RawImport;
use App\Services\AiJobParser;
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

    /** AI parsing can take a while; keep below the Redis queue's retry_after (600s). */
    public int $timeout = 300;

    public function __construct(public string $rawImportId) {}

    public function handle(JobParser $parser, JobImporter $importer, ?AiJobParser $ai = null): void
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

        [$parsed, $method, $aiError] = $this->parse($raw, $parser, $ai);
        $raw->update(['parsed' => $parsed, 'parse_method' => $method, 'ai_error' => $aiError]);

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

    /** @return array{0: array, 1: string, 2: ?string} parsed fields, method used, AI error if it fell back */
    private function parse(RawImport $raw, JobParser $parser, ?AiJobParser $ai): array
    {
        if ($raw->row) {
            return [$parser->fromRow($raw->row), 'structured', null];
        }

        $text = (string) $raw->raw_text;
        if ($ai && AiJobParser::enabled()) {
            try {
                $parsed = $parser->clean($ai->parse($text) + ['description' => $text]);
                if (! empty($parsed['title'])) {
                    return [$parsed, 'ai', null];
                }
                $error = 'AI returned no title.';
            } catch (Throwable $e) {
                $error = $e->getMessage();
                report($e);
            }

            return [$parser->fromText($text), 'rules', 'AI failed, used rules: '.$error];
        }

        return [$parser->fromText($text), 'rules', null];
    }

    public function failed(Throwable $e): void
    {
        RawImport::where('_id', $this->rawImportId)->update(['status' => 'failed', 'error' => $e->getMessage()]);
    }
}
