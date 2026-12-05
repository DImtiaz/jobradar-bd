<?php

namespace App\Services;

use App\Models\Skill;
use Illuminate\Support\Str;

/**
 * Finds known skills in free text: case-insensitive, on word boundaries, with aliases
 * ("js" → JavaScript, "postgres" → PostgreSQL). Overlapping matches keep the longest,
 * so "React Native" does not also count as React.
 */
class SkillExtractor
{
    /** alias (lowercase) => canonical skill name */
    public const ALIASES = [
        'js' => 'JavaScript', 'javascript' => 'JavaScript', 'es6' => 'JavaScript', 'ecmascript' => 'JavaScript',
        'ts' => 'TypeScript',
        'wp' => 'WordPress', 'woo' => 'WooCommerce',
        'postgres' => 'PostgreSQL', 'postgre' => 'PostgreSQL', 'psql' => 'PostgreSQL', 'pgsql' => 'PostgreSQL',
        'mongo' => 'MongoDB',
        'mssql' => 'SQL Server', 'ms sql' => 'SQL Server', 'sql server' => 'SQL Server',
        'elastic search' => 'Elasticsearch', 'elastic' => 'Elasticsearch',
        'node' => 'Node.js', 'nodejs' => 'Node.js', 'node js' => 'Node.js',
        'express' => 'Express.js', 'expressjs' => 'Express.js',
        'vue' => 'Vue.js', 'vuejs' => 'Vue.js', 'vue js' => 'Vue.js', 'vue 3' => 'Vue.js',
        'nuxt' => 'Nuxt.js', 'nuxtjs' => 'Nuxt.js',
        'nextjs' => 'Next.js', 'next js' => 'Next.js',
        'reactjs' => 'React', 'react.js' => 'React', 'react js' => 'React',
        'react-native' => 'React Native',
        'angularjs' => 'Angular',
        'tailwind' => 'Tailwind CSS', 'tailwindcss' => 'Tailwind CSS',
        'inertia' => 'Inertia.js', 'alpine' => 'Alpine.js', 'alpinejs' => 'Alpine.js',
        'html5' => 'HTML', 'css3' => 'CSS',
        'k8s' => 'Kubernetes',
        'golang' => 'Go',
        'dotnet' => '.NET', 'asp.net' => '.NET', 'asp.net core' => '.NET', '.net core' => '.NET',
        'csharp' => 'C#', 'c sharp' => 'C#',
        'amazon web services' => 'AWS', 'microsoft azure' => 'Azure',
        'github actions' => 'CI/CD', 'gitlab ci' => 'CI/CD', 'jenkins' => 'CI/CD', 'continuous integration' => 'CI/CD',
        'restful' => 'REST API', 'rest apis' => 'REST API', 'restful api' => 'REST API', 'restful apis' => 'REST API',
        'spring' => 'Spring Boot', 'springboot' => 'Spring Boot',
        'drf' => 'Django', 'django rest framework' => 'Django',
        'rails' => 'Ruby on Rails', 'ror' => 'Ruby on Rails',
        'spark' => 'Apache Spark', 'pyspark' => 'Apache Spark',
        'apache airflow' => 'Airflow',
        'large language models' => 'LLM', 'llms' => 'LLM',
        'deep learning' => 'Machine Learning',
        'apache kafka' => 'Kafka',
    ];

    /**
     * Skills whose name is also a common English word: only matched in their usual
     * capitalisation ("Go", not "go live"; "React", not "react quickly").
     */
    public const CASE_SENSITIVE = ['Go', 'Swift', 'Dart', 'React', 'Spark', 'Express', 'Spring', 'Rails', 'Node', 'Elastic'];

    /** @var array<string, string> lowercase term => canonical name */
    private array $terms = [];

    /** @param  iterable<string>  $skillNames  canonical skill names that exist */
    public function __construct(iterable $skillNames)
    {
        $known = [];
        foreach ($skillNames as $name) {
            $known[Str::lower($name)] = $name;
            $this->terms[Str::lower($name)] = $name;
        }
        foreach (self::ALIASES as $alias => $canonical) {
            if (isset($known[Str::lower($canonical)])) {
                $this->terms[$alias] = $known[Str::lower($canonical)];
            }
        }
    }

    public static function fromDatabase(): self
    {
        return new self(Skill::pluck('name'));
    }

    /** @return list<string> canonical skill names, in order of first appearance */
    public function extract(string $text): array
    {
        $hits = []; // [start, end, name]
        foreach ($this->terms as $term => $name) {
            $original = $this->originalSpelling($term);
            $caseSensitive = $original !== null;
            $needle = $caseSensitive ? $original : $term;
            $pattern = '/(?<![\p{L}\p{N}_])'.preg_quote($needle, '/').'(?![\p{L}\p{N}_#+])/u'.($caseSensitive ? '' : 'i');

            if (preg_match_all($pattern, $text, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[0] as [$match, $offset]) {
                    if ($caseSensitive && $this->looksLikeOrdinaryWord($text, $offset, strlen($match))) {
                        continue;
                    }
                    $hits[] = [$offset, $offset + strlen($match), $name];
                }
            }
        }

        // Longest match wins where matches overlap; then order by position.
        usort($hits, fn ($a, $b) => [($b[1] - $b[0]), $a[0]] <=> [($a[1] - $a[0]), $b[0]]);
        $taken = [];
        $kept = [];
        foreach ($hits as $hit) {
            foreach ($taken as [$s, $e]) {
                if ($hit[0] < $e && $hit[1] > $s) {
                    continue 2;
                }
            }
            $taken[] = [$hit[0], $hit[1]];
            $kept[] = $hit;
        }
        usort($kept, fn ($a, $b) => $a[0] <=> $b[0]);

        return array_values(array_unique(array_column($kept, 2)));
    }

    /**
     * Maps given skill names (e.g. from a CSV column) to canonical names.
     *
     * @param  list<string>  $names
     * @return array{known: list<string>, unknown: list<string>}
     */
    public function normalize(array $names): array
    {
        $known = [];
        $unknown = [];
        foreach ($names as $name) {
            $key = Str::lower(trim($name));
            if ($key === '') {
                continue;
            }
            isset($this->terms[$key]) ? $known[] = $this->terms[$key] : $unknown[] = trim($name);
        }

        return ['known' => array_values(array_unique($known)), 'unknown' => array_values(array_unique($unknown))];
    }

    /** Words that, right after an ambiguous skill name, show it is being used as plain English. */
    private const ENGLISH_FOLLOWERS = [
        'live', 'ahead', 'through', 'to', 'back', 'out', 'over', 'on', 'beyond', 'further', 'quickly', 'fast',
        'swiftly', 'promptly', 'calmly', 'positively', 'well', 'above', 'into', 'up', 'down', 'off',
    ];

    /** "go live", "react quickly", "swift delivery": the ambiguous word is plain English here. */
    private function looksLikeOrdinaryWord(string $text, int $offset, int $length): bool
    {
        if (! preg_match('/^[ \t]+(\p{L}+)/u', substr($text, $offset + $length, 30), $m)) {
            return false;
        }

        return in_array(mb_strtolower($m[1]), self::ENGLISH_FOLLOWERS, true);
    }

    /** The exact spelling to require for case-sensitive terms, or null for case-insensitive ones. */
    private function originalSpelling(string $term): ?string
    {
        foreach (self::CASE_SENSITIVE as $word) {
            if (Str::lower($word) === $term) {
                return $word;
            }
        }

        return null;
    }
}
