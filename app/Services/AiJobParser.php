<?php

namespace App\Services;

use Anthropic\Client;
use App\Models\JobPost;
use GuzzleHttp\Client as GuzzleClient;
use RuntimeException;

/**
 * Optional LLM parsing of pasted job posts with Claude. The response is constrained to a
 * JSON schema (structured outputs), then normalised by JobParser::clean() like rule output.
 * Any failure throws; the caller falls back to the rule-based parser.
 */
class AiJobParser
{
    private const SYSTEM_PROMPT = <<<'PROMPT'
        You extract structured fields from job posts for a Bangladesh tech job board.

        Rules:
        - Use only what the post states. Use null for anything not stated; do not guess.
        - title: the job title only, without the company name.
        - company: the hiring company's name, or null if the post doesn't name it.
        - location: city or area as written (e.g. "Uttara, Dhaka"); "Remote (Bangladesh)" for remote posts without a place.
        - salary_min / salary_max: monthly amounts in BDT as integers. Convert "80k" to 80000 and "1.5 lakh" to 150000.
          Divide yearly amounts by 12. A single figure sets both. "Up to X" sets only salary_max; "from X" only salary_min.
          "Negotiable" means null.
        - experience_min: the minimum years of experience required, as an integer; 0 for freshers or entry level.
        - skills: technologies, languages, frameworks, databases and tools the post asks for or mentions as a plus,
          using their common names (e.g. "PostgreSQL", "Node.js", "Laravel"). No soft skills.
        PROMPT;

    public function __construct(private ?Client $client = null) {}

    public static function enabled(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    /** @return array raw extracted fields (not yet normalised) */
    public function parse(string $text): array
    {
        $message = $this->client()->beta->messages->create(
            model: config('services.anthropic.model'),
            maxTokens: 16000,
            system: self::SYSTEM_PROMPT,
            messages: [['role' => 'user', 'content' => "Job post:\n\n".$text]],
            outputConfig: [
                // Field extraction is a simple task: low effort keeps it fast and cheap.
                'effort' => 'low',
                'format' => ['type' => 'json_schema', 'schema' => self::schema()],
            ],
            // If the model declines (safety classifier), the API retries on a fallback model in the same call.
            fallbacks: 'default',
            betas: ['server-side-fallback-2026-07-01'],
        );

        if ($message->stopReason === 'refusal') {
            throw new RuntimeException('AI declined to parse this post'.($message->stopDetails?->category ? " ({$message->stopDetails->category})" : '').'.');
        }
        if ($message->stopReason === 'max_tokens') {
            throw new RuntimeException('AI response was cut off (max_tokens).');
        }

        // With a fallback the content can hold several blocks; the answer is the last text block.
        $json = null;
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $json = $block->text;
            }
        }

        $data = json_decode((string) $json, true);
        if (! is_array($data)) {
            throw new RuntimeException('AI returned no usable JSON.');
        }

        return $data;
    }

    public static function schema(): array
    {
        $nullable = fn (array $type) => ['anyOf' => [$type, ['type' => 'null']]];

        return [
            'type' => 'object',
            'properties' => [
                'title' => ['type' => 'string'],
                'company' => $nullable(['type' => 'string']),
                'location' => $nullable(['type' => 'string']),
                'work_mode' => $nullable(['type' => 'string', 'enum' => array_keys(JobPost::WORK_MODES)]),
                'job_type' => $nullable(['type' => 'string', 'enum' => array_keys(JobPost::JOB_TYPES)]),
                'salary_min' => $nullable(['type' => 'integer']),
                'salary_max' => $nullable(['type' => 'integer']),
                'experience_min' => $nullable(['type' => 'integer']),
                'deadline' => $nullable(['type' => 'string', 'description' => 'YYYY-MM-DD']),
                'skills' => ['type' => 'array', 'items' => ['type' => 'string']],
            ],
            'required' => ['title', 'company', 'location', 'work_mode', 'job_type', 'salary_min', 'salary_max', 'experience_min', 'deadline', 'skills'],
            'additionalProperties' => false,
        ];
    }

    private function client(): Client
    {
        if (! self::enabled() && ! $this->client) {
            throw new RuntimeException('AI parsing is not configured (AI_API_KEY is empty).');
        }

        return $this->client ??= new Client(
            apiKey: config('services.anthropic.key'),
            requestOptions: [
                'transporter' => new GuzzleClient(['timeout' => config('services.anthropic.timeout')]),
                'maxRetries' => 1,
            ],
        );
    }
}
