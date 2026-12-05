<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->longText('description');
            $table->string('location');
            $table->enum('work_mode', ['onsite', 'remote', 'hybrid']);
            $table->enum('job_type', ['full_time', 'part_time', 'contract', 'project']);
            $table->unsignedInteger('salary_min')->nullable();
            $table->unsignedInteger('salary_max')->nullable();
            $table->string('currency', 3)->default('BDT');
            $table->unsignedTinyInteger('experience_min')->nullable();
            $table->string('source')->nullable();
            $table->string('source_url')->nullable();
            $table->date('posted_at');
            $table->date('deadline')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'posted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_posts');
    }
};
