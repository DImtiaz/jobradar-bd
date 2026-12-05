<?php

namespace App\Models;

use App\Services\SearchService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

class SavedSearch extends Model
{
    public const MAX_PER_USER = 20;

    protected $fillable = ['user_id', 'name', 'query', 'filters', 'notify', 'last_notified_at'];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'notify' => 'boolean',
            'last_notified_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Filters without sort: sort changes order, not which jobs match. */
    public function matchFilters(): array
    {
        return collect(SearchService::normalizeFilters($this->filters ?? []))->except('sort')->all();
    }

    public function searchUrl(): string
    {
        return route('search', array_filter(['q' => $this->query] + ($this->filters ?? [])));
    }

    public function unsubscribeUrl(): string
    {
        return URL::signedRoute('saved-searches.unsubscribe', ['savedSearch' => $this->id]);
    }

    /** Short human summary, e.g. "laravel · Remote · PHP, Redis · from 80,000 BDT". */
    public function summary(): string
    {
        $f = $this->matchFilters();

        return collect([
            $this->query !== '' ? '“'.$this->query.'”' : 'All jobs',
            isset($f['work_mode']) ? JobPost::WORK_MODES[$f['work_mode']] : null,
            isset($f['job_type']) ? JobPost::JOB_TYPES[$f['job_type']] : null,
            $f['location'] ?? null,
            ! empty($f['skills']) ? implode(', ', $f['skills']) : null,
            isset($f['salary_min']) ? 'from '.number_format($f['salary_min']).' BDT' : null,
            isset($f['salary_max']) ? 'up to '.number_format($f['salary_max']).' BDT' : null,
        ])->filter()->implode(' · ');
    }
}
