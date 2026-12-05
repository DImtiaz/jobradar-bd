<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\JobPost;
use App\Models\Skill;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class JobPostSeeder extends Seeder
{
    public function run(): void
    {
        $path = storage_path('app/seed/jobs.json');
        if (! is_file($path)) {
            throw new RuntimeException("Seed file missing: {$path}");
        }

        $rows = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $skills = Skill::pluck('id', 'name');

        DB::transaction(function () use ($rows, &$skills) {
            foreach ($rows as $row) {
                $company = Company::firstOrCreate(
                    ['slug' => Str::slug($row['company'])],
                    ['name' => $row['company'], 'location' => $row['location'] ?? null],
                );

                $job = JobPost::create([
                    'company_id' => $company->id,
                    'title' => $row['title'],
                    'description' => $row['description'],
                    'location' => $row['location'],
                    'work_mode' => $row['work_mode'],
                    'job_type' => $row['job_type'],
                    'salary_min' => $row['salary_min'] ?? null,
                    'salary_max' => $row['salary_max'] ?? null,
                    'currency' => $row['currency'] ?? 'BDT',
                    'experience_min' => $row['experience_min'] ?? null,
                    'source' => $row['source'] ?? 'manual',
                    'source_url' => $row['source_url'] ?? null,
                    'posted_at' => $row['posted_at'],
                    'deadline' => $row['deadline'] ?? null,
                    'is_active' => $row['is_active'] ?? true,
                ]);

                $ids = collect($row['skills'] ?? [])->map(function (string $name) use (&$skills) {
                    if (! isset($skills[$name])) {
                        $skills[$name] = Skill::create(['name' => $name, 'slug' => SkillSeeder::slugFor($name), 'category' => 'other'])->id;
                    }

                    return $skills[$name];
                });

                $job->skills()->sync($ids->unique()->all());
            }
        });
    }
}
