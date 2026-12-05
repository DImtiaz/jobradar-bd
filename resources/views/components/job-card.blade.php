@props(['job'])
<article class="bg-white rounded-lg shadow-sm p-5 hover:shadow transition">
    <div class="flex items-start justify-between gap-4">
        <div>
            <h2 class="text-lg font-semibold text-gray-900">
                <a href="{{ route('jobs.show', $job) }}" class="hover:text-indigo-600">{{ $job->title }}</a>
            </h2>
            <p class="text-sm text-gray-600">{{ $job->company->name }} · {{ $job->location }}</p>
        </div>
        <span class="shrink-0 text-xs text-gray-500">{{ $job->posted_at->diffForHumans() }}</span>
    </div>

    <div class="mt-3 flex flex-wrap gap-2 text-xs">
        <span class="rounded-full bg-indigo-50 text-indigo-700 px-2 py-0.5">{{ $job->workModeLabel() }}</span>
        <span class="rounded-full bg-gray-100 text-gray-700 px-2 py-0.5">{{ $job->jobTypeLabel() }}</span>
        @if ($salary = $job->salaryLabel())
            <span class="rounded-full bg-green-50 text-green-700 px-2 py-0.5">{{ $salary }}</span>
        @endif
        @if ($job->experience_min)
            <span class="rounded-full bg-amber-50 text-amber-700 px-2 py-0.5">{{ $job->experience_min }}+ yrs</span>
        @endif
    </div>

    @if ($job->skills->isNotEmpty())
        <div class="mt-3 flex flex-wrap gap-1.5">
            @foreach ($job->skills as $skill)
                <span class="text-xs border border-gray-200 text-gray-600 rounded px-1.5 py-0.5">{{ $skill->name }}</span>
            @endforeach
        </div>
    @endif
</article>
