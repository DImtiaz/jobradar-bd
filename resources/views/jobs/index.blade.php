<x-app-layout>
    <x-slot name="title">Tech jobs in Bangladesh</x-slot>
    <x-slot name="description">Latest software and tech job openings in Bangladesh, with salary, skills and work mode for each role.</x-slot>
    <x-slot name="header">
        <h1 class="font-semibold text-xl text-gray-800 leading-tight">Tech jobs in Bangladesh</h1>
        <p class="text-sm text-gray-500 mt-1">{{ number_format($jobs->total()) }} open positions, newest first</p>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            @forelse ($jobs as $job)
                <x-job-card :job="$job" />
            @empty
                <div class="bg-white rounded-lg p-8 text-center text-gray-500">No jobs posted yet.</div>
            @endforelse

            <div>{{ $jobs->links() }}</div>
        </div>
    </div>
</x-app-layout>
