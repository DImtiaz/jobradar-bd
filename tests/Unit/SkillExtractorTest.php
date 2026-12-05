<?php

use App\Services\SkillExtractor;

beforeEach(fn () => $this->x = new SkillExtractor([
    'PHP', 'Laravel', 'JavaScript', 'TypeScript', 'Java', 'PostgreSQL', 'WordPress', 'Node.js', 'Vue.js', 'React',
    'React Native', 'Kubernetes', 'C#', '.NET', 'CI/CD', 'Go', 'Swift', 'Dart', 'Docker', 'SQL', 'MySQL', 'REST API',
]));

test('finds skills case-insensitively on word boundaries', function () {
    expect($this->x->extract('We use laravel and PHP 8 with MySQL; SQL skills a plus.'))
        ->toBe(['Laravel', 'PHP', 'MySQL', 'SQL']);
});

test('resolves aliases', function () {
    expect($this->x->extract('JS/TS, postgres, WP, node.js, Vue 3, k8s, golang, ASP.NET, RESTful APIs'))
        ->toBe(['JavaScript', 'TypeScript', 'PostgreSQL', 'WordPress', 'Node.js', 'Vue.js', 'Kubernetes', 'Go', '.NET', 'REST API']);
});

test('handles symbols in names and does not match inside other words', function () {
    expect($this->x->extract('C#, .NET and CI/CD. JavaScript is not Java.'))->toBe(['C#', '.NET', 'CI/CD', 'JavaScript', 'Java'])
        ->and($this->x->extract('Javascript'))->toBe(['JavaScript'])
        ->and($this->x->extract('dockerized, phpstan, reactive'))->toBe([]);
});

test('longest overlapping match wins', function () {
    expect($this->x->extract('React Native app'))->toBe(['React Native'])
        ->and($this->x->extract('React Native and React web'))->toBe(['React Native', 'React']);
});

test('ambiguous words used as plain English are ignored', function () {
    expect($this->x->extract('We go live soon and react quickly to feedback. Go ahead!'))->toBe([])
        ->and($this->x->extract('Skills: Go, Swift and Dart a plus'))->toBe(['Go', 'Swift', 'Dart'])
        ->and($this->x->extract('Go is a plus'))->toBe(['Go']);
});

test('normalize maps given names and reports unknown ones', function () {
    expect($this->x->normalize(['js', ' laravel ', 'WP', 'Rust', '']))
        ->toBe(['known' => ['JavaScript', 'Laravel', 'WordPress'], 'unknown' => ['Rust']]);
});
