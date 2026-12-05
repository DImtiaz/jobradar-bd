<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Turns an imported item into JobPost fields.
 *
 * - fromRow():  a JSON object or CSV row with named columns (aliases allowed)
 * - fromText(): a pasted job post; reads labelled lines ("Company: …"),
 *               "<title> at <company>" headings and work-mode keywords.
 *
 * Phase 6 adds salary / experience / skill extraction from free text.
 */
class JobParser
{
    private const ALIASES = [
        'title' => ['title', 'job_title', 'position', 'role'],
        'company' => ['company', 'company_name', 'employer', 'organization'],
        'location' => ['location', 'city', 'job_location'],
        'work_mode' => ['work_mode', 'mode', 'workplace', 'remote'],
        'job_type' => ['job_type', 'type', 'employment_type', 'employment_status'],
        'salary_min' => ['salary_min', 'min_salary'],
        'salary_max' => ['salary_max', 'max_salary'],
        'currency' => ['currency'],
        'experience_min' => ['experience_min', 'experience', 'min_experience', 'years_experience'],
        'skills' => ['skills', 'tags', 'tech_stack', 'technologies'],
        'source' => ['source'],
        'source_url' => ['source_url', 'url', 'link', 'apply_url'],
        'posted_at' => ['posted_at', 'posted', 'date', 'published_at'],
        'deadline' => ['deadline', 'apply_before', 'closing_date'],
        'description' => ['description', 'details', 'body', 'job_description'],
    ];

    /** Label words that may start a line in pasted text => field. */
    private const TEXT_LABELS = [
        'title' => ['job title', 'title', 'position', 'role'],
        'company' => ['company', 'company name', 'employer', 'organization'],
        'location' => ['location', 'job location', 'office'],
        'job_type' => ['job type', 'employment type', 'employment status', 'type'],
        'work_mode' => ['work mode', 'workplace', 'workplace type'],
        'deadline' => ['deadline', 'apply before', 'application deadline', 'last date'],
        'source_url' => ['url', 'link', 'apply at', 'apply here'],
    ];

    public function fromRow(array $row): array
    {
        $row = collect($row)->mapWithKeys(fn ($v, $k) => [Str::snake(trim(Str::lower((string) $k)), '_') => $v])->all();

        $out = [];
        foreach (self::ALIASES as $field => $keys) {
            foreach ($keys as $key) {
                if (isset($row[$key]) && $row[$key] !== '' && $row[$key] !== null) {
                    $out[$field] = $row[$key];
                    break;
                }
            }
        }

        return $this->clean($out);
    }

    public function fromText(string $text): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn ($l) => $l !== ''));
        $out = [];

        foreach ($lines as $line) {
            if (! preg_match('/^([A-Za-z ]{2,30})\s*[:\-–]\s*(.+)$/u', $line, $m)) {
                continue;
            }
            $label = Str::lower(trim($m[1]));
            foreach (self::TEXT_LABELS as $field => $labels) {
                if (in_array($label, $labels, true) && ! isset($out[$field])) {
                    $out[$field] = trim($m[2]);
                }
            }
        }

        // First line is the heading: "Senior PHP Developer at Padma Softworks" or just the title.
        $heading = preg_replace('/^(job title|title|position|role)\s*[:\-–]\s*/i', '', $lines[0] ?? '');
        if (preg_match('/^(.{3,120}?)\s+(?:at|@|-|–|\|)\s+([^,|]{2,80})$/u', $heading, $m)) {
            $out['title'] ??= trim($m[1]);
            $out['company'] ??= trim($m[2]);
        }
        $out['title'] ??= $heading;

        $out['work_mode'] ??= $this->detectWorkMode($text);
        $out['description'] = $text;

        return $this->clean($out);
    }

    public function detectWorkMode(string $text): ?string
    {
        $t = Str::lower($text);

        return match (true) {
            (bool) preg_match('/\bhybrid\b/', $t) => 'hybrid',
            (bool) preg_match('/\b(fully remote|remote|work from home|wfh)\b/', $t) => 'remote',
            (bool) preg_match('/\b(on-?site|in[- ]office|office based)\b/', $t) => 'onsite',
            default => null,
        };
    }

    public function normalizeWorkMode(mixed $value): ?string
    {
        if (is_bool($value)) {
            return $value ? 'remote' : 'onsite';
        }
        $v = Str::lower(trim((string) $value));

        return match (true) {
            in_array($v, ['onsite', 'on-site', 'on site', 'office', 'in office', 'no', 'false', '0'], true) => 'onsite',
            in_array($v, ['remote', 'wfh', 'work from home', 'fully remote', 'yes', 'true', '1'], true) => 'remote',
            str_contains($v, 'hybrid') => 'hybrid',
            default => $this->detectWorkMode($v),
        };
    }

    public function normalizeJobType(mixed $value): ?string
    {
        $v = Str::lower(preg_replace('/[\s_\-]+/', ' ', trim((string) $value)));

        return match (true) {
            str_contains($v, 'full') || $v === 'permanent' => 'full_time',
            str_contains($v, 'part') => 'part_time',
            str_contains($v, 'contract') || str_contains($v, 'temporary') => 'contract',
            str_contains($v, 'project') || str_contains($v, 'freelance') || str_contains($v, 'gig') => 'project',
            default => null,
        };
    }

    private function clean(array $out): array
    {
        $int = fn ($v) => is_numeric(str_replace([',', ' '], '', (string) $v)) ? (int) str_replace([',', ' '], '', (string) $v) : null;
        $date = function ($v) {
            try {
                return $v ? Carbon::parse($v)->toDateString() : null;
            } catch (\Throwable) {
                return null;
            }
        };

        if (array_key_exists('work_mode', $out)) {
            $out['work_mode'] = $out['work_mode'] === null ? null : $this->normalizeWorkMode($out['work_mode']);
        }
        if (isset($out['job_type'])) {
            $out['job_type'] = $this->normalizeJobType($out['job_type']);
        }
        foreach (['salary_min', 'salary_max', 'experience_min'] as $f) {
            if (isset($out[$f])) {
                $out[$f] = $int($out[$f]);
            }
        }
        foreach (['posted_at', 'deadline'] as $f) {
            if (isset($out[$f])) {
                $out[$f] = $date($out[$f]);
            }
        }
        if (isset($out['skills']) && is_string($out['skills'])) {
            $out['skills'] = preg_split('/\s*[,;|]\s*/', $out['skills'], -1, PREG_SPLIT_NO_EMPTY);
        }
        if (isset($out['skills'])) {
            $out['skills'] = array_values(array_unique(array_map(fn ($s) => trim((string) $s), (array) $out['skills'])));
        }
        foreach (['title', 'company', 'location', 'source', 'source_url', 'currency'] as $f) {
            if (isset($out[$f])) {
                $out[$f] = Str::limit(trim((string) $out[$f]), 250, '');
            }
        }

        return array_filter($out, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }
}
