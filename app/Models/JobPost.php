<?php

namespace App\Models;

use App\Observers\JobPostObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

#[ObservedBy(JobPostObserver::class)]
class JobPost extends Model
{
    use HasFactory;

    public const WORK_MODES = [
        'onsite' => 'On-site',
        'remote' => 'Remote',
        'hybrid' => 'Hybrid',
    ];

    public const JOB_TYPES = [
        'full_time' => 'Full-time',
        'part_time' => 'Part-time',
        'contract' => 'Contract',
        'project' => 'Project',
    ];

    protected $fillable = [
        'company_id', 'title', 'slug', 'description', 'location', 'work_mode', 'job_type',
        'salary_min', 'salary_max', 'currency', 'experience_min', 'source', 'source_url',
        'posted_at', 'deadline', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'posted_at' => 'date',
            'deadline' => 'date',
            'is_active' => 'boolean',
            'salary_min' => 'integer',
            'salary_max' => 'integer',
            'experience_min' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (JobPost $job) {
            $job->slug ??= static::uniqueSlug($job->title);
        });
    }

    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug(Str::limit($title, 80, ''));
        $slug = $base;
        $i = 2;
        while (static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function salaryLabel(): ?string
    {
        if (! $this->salary_min && ! $this->salary_max) {
            return null;
        }
        $fmt = fn (?int $v) => $v ? number_format($v) : null;
        $range = collect([$fmt($this->salary_min), $fmt($this->salary_max)])->filter()->unique()->implode(' – ');

        return $this->currency.' '.$range.' / month';
    }

    public function workModeLabel(): string
    {
        return self::WORK_MODES[$this->work_mode] ?? $this->work_mode;
    }

    public function jobTypeLabel(): string
    {
        return self::JOB_TYPES[$this->job_type] ?? $this->job_type;
    }
}
