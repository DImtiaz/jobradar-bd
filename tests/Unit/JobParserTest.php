<?php

use App\Services\JobParser;

beforeEach(fn () => $this->parser = new JobParser);

test('fromRow maps aliased columns and cleans values', function () {
    $out = $this->parser->fromRow([
        'Job Title' => ' Go Engineer ', 'Company Name' => 'Padma Softworks', 'City' => 'Dhaka',
        'Remote' => 'yes', 'Employment Type' => 'Full-Time', 'min_salary' => '150,000', 'max_salary' => 250000,
        'Experience' => '4', 'Tags' => 'Go; Docker ,Kubernetes', 'url' => 'https://example.com/job/1',
        'date' => '2026-12-01', 'Details' => 'Build things.',
    ]);

    expect($out)->toBe([
        'title' => 'Go Engineer', 'company' => 'Padma Softworks', 'location' => 'Dhaka', 'work_mode' => 'remote',
        'job_type' => 'full_time', 'salary_min' => 150000, 'salary_max' => 250000, 'experience_min' => 4,
        'skills' => ['Go', 'Docker', 'Kubernetes'], 'source_url' => 'https://example.com/job/1',
        'posted_at' => '2026-12-01', 'description' => 'Build things.',
    ]);
});

test('fromRow drops values it cannot understand', function () {
    expect($this->parser->fromRow(['title' => 'X', 'job_type' => 'whatever', 'posted_at' => 'not a date', 'salary_min' => 'lots']))
        ->toBe(['title' => 'X']);
});

test('fromText reads "title at company" headings and labelled lines', function () {
    $out = $this->parser->fromText("Laravel Engineer at Brahmaputra Systems\nLocation: Banani, Dhaka\nJob type: Part time\nDeadline: 2027-01-15\n\nHybrid role, 2 days in office.");

    expect($out)->toMatchArray([
        'title' => 'Laravel Engineer', 'company' => 'Brahmaputra Systems', 'location' => 'Banani, Dhaka',
        'job_type' => 'part_time', 'deadline' => '2027-01-15', 'work_mode' => 'hybrid',
    ])->and($out['description'])->toStartWith('Laravel Engineer at');
});

test('fromText: labelled company wins, plain heading becomes the title', function () {
    $out = $this->parser->fromText("Senior React Developer\nCompany: Shapla Digital\nWork from home allowed.");

    expect($out)->toMatchArray(['title' => 'Senior React Developer', 'company' => 'Shapla Digital', 'work_mode' => 'remote']);
});

test('work mode and job type normalization', function (string $in, ?string $mode, ?string $type) {
    expect($this->parser->normalizeWorkMode($in))->toBe($mode)
        ->and($this->parser->normalizeJobType($in))->toBe($type);
})->with([
    ['On-site', 'onsite', null],
    ['WFH', 'remote', null],
    ['Hybrid (3 days)', 'hybrid', null],
    ['full_time', null, 'full_time'],
    ['Contractual', null, 'contract'],
    ['Freelance project', null, 'project'],
]);

test('partial work from home reads as hybrid, full remote as remote', function (string $text, ?string $mode) {
    expect($this->parser->detectWorkMode($text))->toBe($mode);
})->with([
    ['Two days work from home each week', 'hybrid'],
    ['WFH on Fridays', 'hybrid'],
    ['This is a fully remote position', 'remote'],
    ['Work from home allowed', 'remote'],
    ['Office based in Gulshan', 'onsite'],
    ['Great team', null],
]);

test('hiring lead-ins are stripped from the title and unlabelled deadlines are read', function () {
    $out = $this->parser->fromText("We're Hiring!! Mid-level Full Stack Engineer – Meghna Cloud Systems\n\nGreat role.\nApply before 2027-01-20.");

    expect($out)->toMatchArray(['title' => 'Mid-level Full Stack Engineer', 'company' => 'Meghna Cloud Systems', 'deadline' => '2027-01-20'])
        ->and($this->parser->fromText("Urgent: React Developer\nDeadline 15 January 2027")['deadline'])->toBe('2027-01-15');
});
