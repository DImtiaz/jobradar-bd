<?php

namespace Database\Seeders;

use App\Models\Skill;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class SkillSeeder extends Seeder
{
    /** name => category (slug overrides for names Str::slug mangles) */
    public const SKILLS = [
        'backend' => ['PHP', 'Laravel', 'Node.js', 'Python', 'Django', 'Celery', 'Java', 'Spring Boot', 'Go', 'C#', '.NET', 'REST API', 'GraphQL', 'gRPC', 'Microservices', 'Kafka', 'Ruby on Rails', 'Express.js'],
        'frontend' => ['JavaScript', 'TypeScript', 'HTML', 'CSS', 'React', 'Next.js', 'Vue.js', 'Nuxt.js', 'Angular', 'Tailwind CSS', 'Redux', 'Inertia.js', 'Alpine.js'],
        'database' => ['MySQL', 'PostgreSQL', 'MongoDB', 'Redis', 'SQL Server', 'SQL', 'Elasticsearch', 'Firebase'],
        'devops' => ['Docker', 'Kubernetes', 'Linux', 'CI/CD', 'AWS', 'Azure', 'Terraform', 'Nginx', 'Prometheus', 'Git', 'Jira'],
        'ai' => ['Machine Learning', 'PyTorch', 'TensorFlow', 'LLM', 'Apache Spark', 'Airflow'],
        'cms' => ['WordPress', 'WooCommerce', 'Elementor', 'Shopify'],
        'mobile' => ['Flutter', 'Dart', 'Kotlin', 'Android', 'Swift', 'React Native'],
        'other' => ['Selenium', 'Cypress'],
    ];

    public const SLUGS = ['C#' => 'csharp', '.NET' => 'dotnet', 'CI/CD' => 'ci-cd', 'Node.js' => 'nodejs', 'Vue.js' => 'vuejs',
        'Next.js' => 'nextjs', 'Nuxt.js' => 'nuxtjs', 'Express.js' => 'expressjs', 'Inertia.js' => 'inertiajs', 'Alpine.js' => 'alpinejs'];

    public static function slugFor(string $name): string
    {
        return self::SLUGS[$name] ?? Str::slug($name);
    }

    public function run(): void
    {
        foreach (self::SKILLS as $category => $names) {
            foreach ($names as $name) {
                Skill::updateOrCreate(['slug' => self::slugFor($name)], ['name' => $name, 'category' => $category]);
            }
        }
    }
}
