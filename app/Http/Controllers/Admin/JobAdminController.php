<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\JobPostRequest;
use App\Models\Company;
use App\Models\JobPost;
use App\Models\Skill;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class JobAdminController extends Controller
{
    public function index(Request $request): View
    {
        $jobs = JobPost::with('company')
            ->when($request->string('q')->trim()->value(), fn ($q, $term) => $q->where('title', 'like', "%{$term}%"))
            ->latest('posted_at')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.jobs.index', compact('jobs'));
    }

    public function create(): View
    {
        return view('admin.jobs.form', $this->formData(new JobPost([
            'posted_at' => now(),
            'currency' => 'BDT',
            'is_active' => true,
            'source' => 'manual',
        ])));
    }

    public function store(JobPostRequest $request): RedirectResponse
    {
        $job = DB::transaction(function () use ($request) {
            $job = JobPost::create($request->safe()->except('skills'));
            $job->skills()->sync($request->validated('skills', []));

            return $job;
        });

        return redirect()->route('admin.jobs.index')->with('success', "Job \"{$job->title}\" created.");
    }

    public function edit(JobPost $job): View
    {
        return view('admin.jobs.form', $this->formData($job->load('skills')));
    }

    public function update(JobPostRequest $request, JobPost $job): RedirectResponse
    {
        DB::transaction(function () use ($request, $job) {
            $data = $request->safe()->except('skills');
            if ($data['title'] !== $job->title) {
                $data['slug'] = JobPost::uniqueSlug($data['title'], $job->id);
            }
            $job->update($data);
            $job->skills()->sync($request->validated('skills', []));
        });

        return redirect()->route('admin.jobs.index')->with('success', "Job \"{$job->title}\" updated.");
    }

    public function destroy(JobPost $job): RedirectResponse
    {
        $job->delete();

        return redirect()->route('admin.jobs.index')->with('success', "Job \"{$job->title}\" deleted.");
    }

    private function formData(JobPost $job): array
    {
        return [
            'job' => $job,
            'companies' => Company::orderBy('name')->get(['id', 'name']),
            'skillsByCategory' => Skill::orderBy('name')->get()->groupBy('category'),
            'selectedSkills' => old('skills', $job->exists ? $job->skills->pluck('id')->all() : []),
        ];
    }
}
