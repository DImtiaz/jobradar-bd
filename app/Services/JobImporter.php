<?php

namespace App\Services;

use App\Models\Company;
use App\Models\JobPost;
use App\Models\Skill;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Creates a JobPost from parser output. Throws ValidationException when it can't. */
class JobImporter
{
    /**
     * @param  array  $parsed  JobParser output
     * @return array{job: JobPost, unknown_skills: list<string>}
     */
    public function import(array $parsed, ?int $defaultCompanyId = null, string $source = 'import'): array
    {
        $data = $parsed + [
            'location' => 'Dhaka',
            'work_mode' => 'onsite',
            'job_type' => 'full_time',
            'currency' => 'BDT',
            'source' => $source,
            'posted_at' => now()->toDateString(),
        ];

        if (empty($data['company']) && ! $defaultCompanyId) {
            throw ValidationException::withMessages(['company' => 'No company found in the post and no default company chosen.']);
        }

        // Older-than-posted deadlines are dropped rather than failing the whole import.
        if (! empty($data['deadline']) && $data['deadline'] < $data['posted_at']) {
            unset($data['deadline']);
        }

        $validated = Validator::make($data, [
            'title' => ['required', 'string', 'min:3', 'max:255'],
            'description' => ['required', 'string', 'min:20'],
            'location' => ['required', 'string', 'max:255'],
            'work_mode' => ['required', Rule::in(array_keys(JobPost::WORK_MODES))],
            'job_type' => ['required', Rule::in(array_keys(JobPost::JOB_TYPES))],
            'salary_min' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'salary_max' => ['nullable', 'integer', 'min:0', 'max:100000000', 'gte:salary_min'],
            'currency' => ['required', 'string', 'size:3'],
            'experience_min' => ['nullable', 'integer', 'min:0', 'max:50'],
            'source' => ['nullable', 'string', 'max:50'],
            'source_url' => ['nullable', 'url', 'max:255'],
            'posted_at' => ['required', 'date'],
            'deadline' => ['nullable', 'date'],
            'skills' => ['array'],
        ])->validate();

        return DB::transaction(function () use ($validated, $data, $defaultCompanyId) {
            $company = ! empty($data['company'])
                ? Company::firstOrCreate(['slug' => Str::slug($data['company'])], ['name' => $data['company']])
                : Company::findOrFail($defaultCompanyId);

            $job = JobPost::create(collect($validated)->except('skills')->all() + ['company_id' => $company->id]);

            // Only attach skills we already know; report the rest instead of inventing new ones.
            $names = collect($validated['skills'] ?? []);
            $known = Skill::whereIn(DB::raw('LOWER(name)'), $names->map(fn ($n) => Str::lower($n)))->get();
            $job->skills()->sync($known->pluck('id'));

            $knownLower = $known->map(fn ($s) => Str::lower($s->name));
            $unknown = $names->reject(fn ($n) => $knownLower->contains(Str::lower($n)))->values()->all();

            return ['job' => $job, 'unknown_skills' => $unknown];
        });
    }
}
