<x-app-layout>
    <x-slot name="title">Manage jobs</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h1 class="font-semibold text-xl text-gray-800">Manage jobs</h1>
            <a href="{{ route('admin.jobs.create') }}" class="rounded-md bg-indigo-600 px-4 py-2 text-sm text-white hover:bg-indigo-700">New job</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="GET" class="mb-4">
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Filter by title…" class="w-full sm:w-80 rounded-md border-gray-300 text-sm">
            </form>

            <div class="bg-white shadow-sm rounded-lg overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-left text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Title</th>
                            <th class="px-4 py-3">Company</th>
                            <th class="px-4 py-3">Mode</th>
                            <th class="px-4 py-3">Posted</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($jobs as $job)
                            <tr>
                                <td class="px-4 py-3"><a href="{{ route('jobs.show', $job) }}" class="font-medium text-gray-900 hover:text-indigo-600">{{ $job->title }}</a></td>
                                <td class="px-4 py-3 text-gray-600">{{ $job->company->name }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $job->workModeLabel() }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $job->posted_at->format('Y-m-d') }}</td>
                                <td class="px-4 py-3">
                                    <span @class(['text-xs rounded-full px-2 py-0.5', 'bg-green-50 text-green-700' => $job->is_active, 'bg-gray-100 text-gray-500' => ! $job->is_active])>{{ $job->is_active ? 'Active' : 'Inactive' }}</span>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <a href="{{ route('admin.jobs.edit', $job->id) }}" class="text-indigo-600 hover:underline">Edit</a>
                                    <form method="POST" action="{{ route('admin.jobs.destroy', $job->id) }}" class="inline" onsubmit="return confirm('Delete this job?')">
                                        @csrf @method('DELETE')
                                        <button class="ms-3 text-red-600 hover:underline">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">No jobs found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $jobs->links() }}</div>
        </div>
    </div>
</x-app-layout>
