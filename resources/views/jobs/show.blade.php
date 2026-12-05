<x-app-layout>
    <x-slot name="title">{{ $job->title }} at {{ $job->company->name }}</x-slot>
    <x-slot name="description">{{ $job->title }} at {{ $job->company->name }}, {{ $job->location }}. {{ $job->description }}</x-slot>
    <x-slot name="header">
        <a href="{{ route('jobs.index') }}" class="text-sm text-indigo-600 hover:underline">&larr; All jobs</a>
        <h1 class="mt-2 font-semibold text-2xl text-gray-900">{{ $job->title }}</h1>
        <p class="text-gray-600">
            @if ($job->company->website)
                <a href="{{ $job->company->website }}" class="hover:underline" rel="noopener" target="_blank">{{ $job->company->name }}</a>
            @else
                {{ $job->company->name }}
            @endif
            · {{ $job->location }}
        </p>
        @unless ($job->is_active)
            <p class="mt-2 text-sm text-red-600">This job is inactive and hidden from the public.</p>
        @endunless
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 grid gap-6 md:grid-cols-3">
            <div class="md:col-span-2 bg-white rounded-lg shadow-sm p-6">
                <div class="prose max-w-none whitespace-pre-line text-gray-800">{{ $job->description }}</div>
            </div>

            <aside class="bg-white rounded-lg shadow-sm p-6 space-y-3 text-sm h-fit">
                <dl class="space-y-3">
                    <div><dt class="text-gray-500">Work mode</dt><dd class="font-medium">{{ $job->workModeLabel() }}</dd></div>
                    <div><dt class="text-gray-500">Job type</dt><dd class="font-medium">{{ $job->jobTypeLabel() }}</dd></div>
                    <div><dt class="text-gray-500">Salary</dt><dd class="font-medium">{{ $job->salaryLabel() ?? 'Negotiable' }}</dd></div>
                    @if ($job->experience_min !== null)
                        <div><dt class="text-gray-500">Experience</dt><dd class="font-medium">{{ $job->experience_min }}+ years</dd></div>
                    @endif
                    <div><dt class="text-gray-500">Posted</dt><dd class="font-medium">{{ $job->posted_at->format('j M Y') }}</dd></div>
                    @if ($job->deadline)
                        <div><dt class="text-gray-500">Deadline</dt><dd class="font-medium">{{ $job->deadline->format('j M Y') }}</dd></div>
                    @endif
                </dl>

                @if ($job->skills->isNotEmpty())
                    <div>
                        <p class="text-gray-500 mb-1">Skills</p>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($job->skills as $skill)
                                <span class="text-xs bg-gray-100 text-gray-700 rounded px-1.5 py-0.5">{{ $skill->name }}</span>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($job->source_url)
                    <a href="{{ $job->source_url }}" target="_blank" rel="noopener nofollow" class="block text-center rounded-md bg-indigo-600 text-white py-2 hover:bg-indigo-700">Apply on source</a>
                @endif

                @if (auth()->user()?->isAdmin())
                    <a href="{{ route('admin.jobs.edit', $job->id) }}" class="block text-center rounded-md border border-gray-300 py-2 hover:bg-gray-50">Edit job</a>
                @endif
            </aside>
        </div>
    </div>
</x-app-layout>
