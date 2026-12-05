<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Skill extends Model
{
    use HasFactory;

    public const CATEGORIES = ['backend', 'frontend', 'database', 'devops', 'ai', 'cms', 'mobile', 'other'];

    protected $fillable = ['name', 'slug', 'category'];

    protected static function booted(): void
    {
        static::creating(function (Skill $skill) {
            $skill->slug ??= Str::slug($skill->name);
        });
    }

    public function jobPosts(): BelongsToMany
    {
        return $this->belongsToMany(JobPost::class);
    }
}
