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
 * Free text also gets salary ranges, minimum experience, location and skills
 * (via SkillExtractor) pulled out with rules.
 */
class JobParser
{
    /** Areas that imply Dhaka, and other cities, for location detection. */
    private const DHAKA_AREAS = ['Gulshan', 'Banani', 'Uttara', 'Mirpur', 'Dhanmondi', 'Mohakhali', 'Bashundhara', 'Motijheel',
        'Tejgaon', 'Badda', 'Baridhara', 'Niketan', 'Farmgate', 'Panthapath', 'Mohammadpur', 'Khilgaon', 'Rampura', 'Kawran Bazar', 'Karwan Bazar'];

    private const CITIES = ['Dhaka', 'Chattogram', 'Chittagong', 'Sylhet', 'Khulna', 'Rajshahi', 'Barishal', 'Barisal', 'Rangpur',
        'Mymensingh', 'Cumilla', 'Comilla', 'Narayanganj', 'Gazipur', 'Savar', 'Bogura', 'Jessore', 'Jashore', 'Cox\'s Bazar'];

    private const NUMBER_WORDS = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7,
        'eight' => 8, 'nine' => 9, 'ten' => 10];

    public function __construct(private ?SkillExtractor $skills = null) {}

    private const ALIASES = [
        'title' => ['title', 'job_title', 'position', 'role'],
        'company' => ['company', 'company_name', 'employer', 'organization'],
        'location' => ['location', 'city', 'job_location'],
        'work_mode' => ['work_mode', 'mode', 'workplace', 'remote'],
        'job_type' => ['job_type', 'type', 'employment_type', 'employment_status'],
        'salary' => ['salary', 'salary_range', 'compensation', 'pay'],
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
        'salary' => ['salary', 'salary range', 'compensation', 'remuneration', 'pay', 'monthly salary'],
        'experience' => ['experience', 'experience required', 'required experience', 'min experience', 'minimum experience'],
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

        if (isset($out['salary']) && ! isset($out['salary_min']) && ! isset($out['salary_max'])) {
            $out += $this->parseSalary('Salary: '.$out['salary']);
        }
        unset($out['salary']);

        if (is_string($out['experience_min'] ?? null) && ! is_numeric($out['experience_min'])) {
            $out['experience_min'] = $this->parseExperience('Experience: '.$out['experience_min']);
        }

        if (empty($out['skills']) && ! empty($out['description']) && $this->skills) {
            $out['skills'] = $this->skills->extract($out['description']);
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
        // Drop "We're hiring!!", "Urgent:", "Job opening –" and similar lead-ins.
        $heading = preg_replace('/^(?:(?:we(?:\'|’)?re|we are|now)\s+hiring|hiring|urgent(?:ly)?(?:\s+hiring)?|job (?:opening|vacancy|circular)|vacancy|opening)\s*[!:.\-–—]*\s*/iu', '', $heading);
        if (preg_match('/^(.{3,120}?)\s+(?:at|@|-|–|\|)\s+([^,|]{2,80})$/u', $heading, $m)) {
            $out['title'] ??= trim($m[1]);
            $out['company'] ??= trim($m[2]);
        }
        $out['title'] ??= $heading;

        $out['work_mode'] ??= $this->detectWorkMode($text);

        // "Apply before 20 January 2027" without a colon
        if (! isset($out['deadline']) && preg_match('/\b(?:apply\s+(?:before|by)|deadline|last date(?:\s+to apply)?)\s*:?\s*([0-9]{1,4}[^\n,;]{2,25})/i', $text, $m)) {
            $out['deadline'] = trim($m[1], ' .');
        }

        $out += $this->parseSalary(isset($out['salary']) ? 'Salary: '.$out['salary'] : $text);
        unset($out['salary']);

        $exp = isset($out['experience']) ? $this->parseExperience('Experience: '.$out['experience']) : null;
        $out['experience_min'] = $exp ?? $this->parseExperience($text);
        unset($out['experience']);

        // A labelled place like "Gulshan" or "Chittagong" is normalised the same way as a detected one.
        if (isset($out['location']) && ! str_contains($out['location'], ',')) {
            $out['location'] = $this->detectLocation($out['location']) ?? $out['location'];
        }
        $out['location'] ??= $this->detectLocation($text, $out['work_mode'] ?? null);

        if ($this->skills) {
            $out['skills'] = $this->skills->extract($text);
        }

        $out['description'] = $text;

        return $this->clean($out);
    }

    /**
     * Monthly salary range from text. Understands "100000 - 200000", "80k–150k", "BDT 40,000",
     * "Tk. 50,000-70,000/month", "1.5 lakh", "up to 90k", "from 60k", yearly amounts (÷12).
     * Only looks at lines that talk about pay, so other numbers are ignored.
     *
     * @return array{salary_min?: int, salary_max?: int}
     */
    public function parseSalary(string $text): array
    {
        $keyword = '/\b(salary|salaries|compensation|remuneration|pay|package|ctc|bdt|tk|taka)\b|৳/iu';
        $lines = array_filter(preg_split('/\R/u', $text), fn ($l) => preg_match($keyword, $l));

        $amount = '(\d{1,3}(?:,\d{2,3})+|\d+(?:\.\d+)?)\s*(k|K|LPA|lpa|lakhs?|lacs?|lac|L)?\b';

        foreach ($lines as $line) {
            if (preg_match('/\bnegotiable\b/i', $line) && ! preg_match('/\d/', $line)) {
                continue;
            }
            $yearly = (bool) preg_match('/\b(per\s+(year|annum)|yearly|annual(ly)?|p\.?a\.?|lpa|\/\s*y(ea)?r)\b/i', $line);
            $toMonthly = fn (int $v) => $yearly ? (int) round($v / 12) : $v;

            // Range: "80k - 150k", "50,000–70,000", "80 to 150k" (unit on either side)
            if (preg_match('/'.$amount.'\s*(?:-|–|—|to)\s*'.$amount.'/u', $line, $m)) {
                $m += ['', '', '', '', ''];
                $unit = $m[2] ?: $m[4];
                $min = $this->toNumber($m[1], $m[2] ?: $unit);
                $max = $this->toNumber($m[3], $m[4] ?: $unit);
                if ($this->plausibleSalary($min) && $this->plausibleSalary($max) && $min <= $max) {
                    return ['salary_min' => $toMonthly($min), 'salary_max' => $toMonthly($max)];
                }
            }

            // Single amount, possibly "up to" / "from" / "50k+"
            if (preg_match_all('/'.$amount.'(\+)?/u', $line, $all, PREG_SET_ORDER)) {
                foreach ($all as $m) {
                    $value = $this->toNumber($m[1], $m[2] ?? '');
                    if (! $this->plausibleSalary($value)) {
                        continue;
                    }
                    $value = $toMonthly($value);
                    if (preg_match('/\b(up\s*to|upto|max(imum)?|not more than)\b/i', $line)) {
                        return ['salary_max' => $value];
                    }
                    if (! empty($m[3]) || preg_match('/\b(from|min(imum)?|starting|at least|start(s)? at)\b/i', $line)) {
                        return ['salary_min' => $value];
                    }

                    return ['salary_min' => $value, 'salary_max' => $value];
                }
            }
        }

        return [];
    }

    /**
     * Minimum years of experience: "at least 5 years", "4+ years", "minimum 3 years",
     * "3-5 years", "2 yrs of experience", "Experience: 3 years", "two years", "fresher" (0).
     * Only counts numbers in sentences about experience.
     */
    public function parseExperience(string $text): ?int
    {
        $words = implode('|', array_keys(self::NUMBER_WORDS));
        $num = '(\d{1,2}|'.$words.')';

        foreach (preg_split('/(?<=[.!?;])\s+|\R/u', $text) as $sentence) {
            if (preg_match('/\b(freshers?|fresh graduates?|entry[- ]level|no (prior )?experience( required)?)\b/i', $sentence)) {
                return 0;
            }
            if (! preg_match('/\bexp(erience[ds]?)?\b/i', $sentence)) {
                continue;
            }

            $patterns = [
                '/\b(?:at\s+least|minimum(?:\s+of)?|min\.?|not less than)\s+'.$num.'\+?\s*(?:years?|yrs?)/i',
                '/\b'.$num.'\s*(?:-|–|to)\s*\d{1,2}\s*(?:years?|yrs?)/i',
                '/\b'.$num.'\s*\+\s*(?:years?|yrs?)/i',
                '/\b'.$num.'\s*(?:years?|yrs?)\b/i',
            ];
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $sentence, $m)) {
                    $n = is_numeric($m[1]) ? (int) $m[1] : self::NUMBER_WORDS[Str::lower($m[1])];

                    return $n <= 30 ? $n : null;
                }
            }
        }

        return null;
    }

    /** "Uttara" → "Uttara, Dhaka"; a city name; "Remote (Bangladesh)" for remote posts with no place. */
    public function detectLocation(string $text, ?string $workMode = null): ?string
    {
        foreach (self::DHAKA_AREAS as $area) {
            if (preg_match('/\b'.preg_quote($area, '/').'\b/i', $text)) {
                return $area.', Dhaka';
            }
        }
        foreach (self::CITIES as $city) {
            if (preg_match('/\b'.preg_quote($city, '/').'\b/i', $text)) {
                return ['Chittagong' => 'Chattogram', 'Barisal' => 'Barishal', 'Comilla' => 'Cumilla', 'Jessore' => 'Jashore'][$city] ?? $city;
            }
        }

        return $workMode === 'remote' ? 'Remote (Bangladesh)' : null;
    }

    private function toNumber(string $digits, ?string $unit): int
    {
        $value = (float) str_replace(',', '', $digits);
        $unit = Str::lower((string) $unit);

        return (int) round(match (true) {
            $unit === 'k' => $value * 1000,
            in_array($unit, ['l', 'lpa', 'lakh', 'lakhs', 'lac', 'lacs'], true) => $value * 100000,
            default => $value,
        });
    }

    private function plausibleSalary(int $value): bool
    {
        return $value >= 5000 && $value <= 50000000;
    }

    public function detectWorkMode(string $text): ?string
    {
        $t = Str::lower($text);

        return match (true) {
            (bool) preg_match('/\bhybrid\b/', $t) => 'hybrid',
            // "two days work from home each week", "WFH on Fridays": part-time remote is hybrid
            (bool) preg_match('/\b(\d|one|two|three|four|some|occasional|partial)\s+days?\s+(a week\s+|per week\s+|of\s+)?(work(ing)? from home|wfh|remote)\b/', $t),
            (bool) preg_match('/\b(work from home|wfh|remote)\s+(on\s+)?(fridays|mondays|some days|\d+ days?)\b/', $t) => 'hybrid',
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

    /** Normalises any parser output (rules or AI) into clean JobPost fields. */
    public function clean(array $out): array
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
            $out['skills'] = array_values(array_unique(array_filter(array_map(fn ($s) => trim((string) $s), (array) $out['skills']))));
        }
        foreach (['title', 'company', 'location', 'source', 'source_url', 'currency'] as $f) {
            if (isset($out[$f])) {
                $out[$f] = Str::limit(trim((string) $out[$f]), 250, '');
            }
        }

        return array_filter($out, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }
}
