<?php

use Anthropic\Client;
use App\Jobs\ProcessImport;
use App\Models\Company;
use App\Models\JobPost;
use App\Models\Mongo\RawImport;
use App\Models\Skill;
use App\Services\AiJobParser;
use App\Services\JobImporter;
use App\Services\JobParser;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

const AI_POST = "Backend role at Padma Softworks\n\nWe need someone with 4+ years experience in PHP. Pay is good.";

/** A Claude client whose HTTP calls hit a mock; $history collects the requests. */
function mockClaude(array $responses, array &$history): Client
{
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));

    return new Client(apiKey: 'test-key', requestOptions: ['transporter' => new GuzzleClient(['handler' => $stack]), 'maxRetries' => 0]);
}

function claudeReply(array $fields, string $stopReason = 'end_turn'): Response
{
    return new Response(200, ['Content-Type' => 'application/json'], json_encode([
        'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
        'content' => [['type' => 'text', 'text' => json_encode($fields)]],
        'stop_reason' => $stopReason, 'stop_sequence' => null, 'stop_details' => null,
        'usage' => ['input_tokens' => 100, 'output_tokens' => 50],
    ]));
}

function aiFields(array $overrides = []): array
{
    return array_merge([
        'title' => 'Senior Backend Engineer', 'company' => 'Padma Softworks', 'location' => 'Uttara, Dhaka',
        'work_mode' => 'hybrid', 'job_type' => 'full_time', 'salary_min' => 120000, 'salary_max' => 180000,
        'experience_min' => 4, 'deadline' => null, 'skills' => ['PHP', 'laravel', 'Rust'],
    ], $overrides);
}

function processWithAi(?AiJobParser $ai): RawImport
{
    $raw = RawImport::create(['format' => 'text', 'raw_text' => AI_POST, 'raw_hash' => RawImport::hashFor(AI_POST), 'source' => 'manual', 'status' => 'pending']);
    (new ProcessImport((string) $raw->id))->handle(app(JobParser::class), app(JobImporter::class), $ai);

    return $raw->fresh();
}

beforeEach(function () {
    freshMongo();
    collect(['PHP', 'Laravel'])->each(fn ($n) => Skill::factory()->create(['name' => $n]));
    config(['services.anthropic.key' => 'test-key']);
});

test('AI parser sends a schema-constrained request and returns the fields', function () {
    $history = [];
    $ai = new AiJobParser(mockClaude([claudeReply(aiFields())], $history));

    expect($ai->parse(AI_POST))->toBe(aiFields());

    $request = $history[0]['request'];
    $body = json_decode((string) $request->getBody(), true);
    expect((string) $request->getUri())->toEndWith('/v1/messages')
        ->and($request->getHeaderLine('Authorization'))->toBe('Bearer test-key')
        ->and($request->getHeaderLine('anthropic-beta'))->toContain('server-side-fallback-2026-07-01')
        ->and($body['model'])->toBe('claude-opus-5-5')
        ->and($body['fallbacks'])->toBe('default')
        ->and($body['output_config']['effort'])->toBe('low')
        ->and($body['output_config']['format']['type'])->toBe('json_schema')
        ->and($body['output_config']['format']['schema']['required'])->toContain('salary_min', 'skills')
        ->and($body['messages'][0]['content'])->toContain('4+ years experience');
});

test('AI mode imports the job and logs the method', function () {
    $history = [];
    $raw = processWithAi(new AiJobParser(mockClaude([claudeReply(aiFields())], $history)));

    $job = JobPost::sole();
    expect($raw->status)->toBe('parsed')
        ->and($raw->parse_method)->toBe('ai')
        ->and($raw->ai_error)->toBeNull()
        ->and($raw->unknown_skills)->toBe(['Rust'])
        ->and($job->title)->toBe('Senior Backend Engineer')
        ->and($job->salary_min)->toBe(120000)
        ->and($job->work_mode)->toBe('hybrid')
        ->and($job->skills->pluck('name')->sort()->values()->all())->toBe(['Laravel', 'PHP'])
        ->and($job->description)->toBe(AI_POST);
});

test('falls back to rules when the AI call fails, and records why', function (Response $reply, string $reason) {
    $history = [];
    $raw = processWithAi(new AiJobParser(mockClaude([$reply], $history)));

    expect($raw->status)->toBe('parsed')
        ->and($raw->parse_method)->toBe('rules')
        ->and($raw->ai_error)->toContain($reason)
        ->and($raw->parsed['experience_min'])->toBe(4)        // from the rule-based parser
        ->and(JobPost::sole()->company->name)->toBe('Padma Softworks');
})->with([
    'API error' => [new Response(500, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"api_error","message":"boom"}}'), 'AI failed'],
    'refusal' => [claudeReply(['title' => ''], 'refusal'), 'declined'],
    'truncated' => [claudeReply(['title' => 'x'], 'max_tokens'), 'cut off'],
    'empty title' => [claudeReply(aiFields(['title' => ''])), 'no title'],
]);

test('without AI_API_KEY the rule-based parser is used and the API is never called', function () {
    config(['services.anthropic.key' => null]);
    $history = [];
    $raw = processWithAi(new AiJobParser(mockClaude([], $history)));

    expect($raw->parse_method)->toBe('rules')->and($raw->ai_error)->toBeNull()->and($history)->toBe([]);
});

test('rule-based text parsing fills salary, experience, location and skills', function () {
    config(['services.anthropic.key' => null]);
    Company::factory()->create(['name' => 'Padma Softworks']);
    $text = "Laravel Developer at Padma Softworks\nOffice: Gulshan\n\nSalary: 80k-120k per month. At least 3 years experience with laravel, PHP and js.";

    $raw = RawImport::create(['format' => 'text', 'raw_text' => $text, 'raw_hash' => RawImport::hashFor($text), 'status' => 'pending']);
    (new ProcessImport((string) $raw->id))->handle(app(JobParser::class), app(JobImporter::class), app(AiJobParser::class));

    $job = JobPost::sole();
    expect($job->salary_min)->toBe(80000)->and($job->salary_max)->toBe(120000)
        ->and($job->experience_min)->toBe(3)
        ->and($job->location)->toBe('Gulshan, Dhaka')
        ->and($job->skills->pluck('name')->sort()->values()->all())->toBe(['Laravel', 'PHP'])
        ->and($raw->fresh()->unknown_skills)->toBe([]);
});
