<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\JobPost;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobPost>
 */
class JobPostFactory extends Factory
{
    public function definition(): array
    {
        $min = fake()->numberBetween(3, 15) * 10000;

        return [
            'company_id' => Company::factory(),
            'title' => fake()->jobTitle(),
            'description' => fake()->paragraphs(3, true),
            'location' => 'Dhaka',
            'work_mode' => fake()->randomElement(['onsite', 'remote', 'hybrid']),
            'job_type' => 'full_time',
            'salary_min' => $min,
            'salary_max' => $min + 50000,
            'currency' => 'BDT',
            'experience_min' => fake()->numberBetween(0, 8),
            'source' => 'manual',
            'posted_at' => fake()->dateTimeBetween('-60 days'),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
