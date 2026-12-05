<?php

use App\Services\JobParser;

beforeEach(fn () => $this->parser = new JobParser);

test('salary formats', function (string $text, array $expected) {
    expect($this->parser->parseSalary($text))->toBe($expected);
})->with([
    'plain range' => ['Salary: 100000 - 200000', ['salary_min' => 100000, 'salary_max' => 200000]],
    'k range, en dash' => ['Salary: 80k–150k per month', ['salary_min' => 80000, 'salary_max' => 150000]],
    'unit only at end' => ['Salary: 80 to 120k', ['salary_min' => 80000, 'salary_max' => 120000]],
    'BDT single' => ['Salary: BDT 40,000', ['salary_min' => 40000, 'salary_max' => 40000]],
    'Tk range /month' => ['Tk. 50,000-70,000/month', ['salary_min' => 50000, 'salary_max' => 70000]],
    'taka sign' => ['Monthly ৳ 60,000 – 90,000', ['salary_min' => 60000, 'salary_max' => 90000]],
    'lakh' => ['Salary: 1.5 lakh', ['salary_min' => 150000, 'salary_max' => 150000]],
    'lakh range' => ['Compensation: 1 - 1.5 lakh', ['salary_min' => 100000, 'salary_max' => 150000]],
    'up to' => ['Salary up to 90k', ['salary_max' => 90000]],
    'from' => ['Salary from 60k', ['salary_min' => 60000]],
    'plus' => ['Salary: 50k+', ['salary_min' => 50000]],
    'yearly, Indian grouping' => ['Salary: BDT 12,00,000 per year', ['salary_min' => 100000, 'salary_max' => 100000]],
    'LPA' => ['Salary: 6 - 9 LPA', ['salary_min' => 50000, 'salary_max' => 75000]],
    'negotiable' => ['Salary: Negotiable', []],
    'number without pay context' => ['We have 250 employees and 3000 users', []],
    'pay line among others' => ["Team of 40 engineers.\nSalary: 70,000 - 95,000 BDT\nOffice in Banani", ['salary_min' => 70000, 'salary_max' => 95000]],
]);

test('experience formats', function (string $text, ?int $expected) {
    expect($this->parser->parseExperience($text))->toBe($expected);
})->with([
    ['At least 5 years of experience', 5],
    ['4+ years experience in PHP', 4],
    ['Minimum 3 years experience', 3],
    ['Minimum of 6 yrs experience required', 6],
    ['3-5 years of experience', 3],
    ['2 to 4 years experience with React', 2],
    ['2 yrs exp. with Laravel', 2],
    ['Experience: 3 years', 3],
    ['Experience: 5+ yrs', 5],
    ['Two years of professional experience', 2],
    ['Freshers are welcome to apply', 0],
    ['Entry-level role, no experience required', 0],
    ['We have been around for 10 years', null],
    ['Great experience working with us', null],
]);

test('location detection', function (string $text, ?string $mode, ?string $expected) {
    expect($this->parser->detectLocation($text, $mode))->toBe($expected);
})->with([
    ['Our office is in Banani.', null, 'Banani, Dhaka'],
    ['Join our Chittagong team', null, 'Chattogram'],
    ['Based in Sylhet', null, 'Sylhet'],
    ['Work from anywhere', 'remote', 'Remote (Bangladesh)'],
    ['Nothing about place', 'onsite', null],
]);
