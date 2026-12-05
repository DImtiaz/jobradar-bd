<?php

namespace App\Http\Controllers;

use App\Models\JobPost;
use Illuminate\View\View;

class JobController extends Controller
{
    public function index(): View
    {
        $jobs = JobPost::active()
            ->with(['company', 'skills'])
            ->latest('posted_at')
            ->latest('id')
            ->paginate(15);

        return view('jobs.index', compact('jobs'));
    }

    public function show(JobPost $job): View
    {
        abort_unless($job->is_active || auth()->user()?->isAdmin(), 404);

        $job->load(['company', 'skills']);

        return view('jobs.show', compact('job'));
    }
}
