<x-app-layout>
    <x-slot name="title">Imports</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h1 class="font-semibold text-xl text-gray-800">Imports</h1>
            <a href="{{ route('admin.imports.create') }}" class="rounded-md bg-indigo-600 px-4 py-2 text-sm text-white hover:bg-indigo-700">New import</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <nav class="mb-4 flex flex-wrap gap-2 text-sm">
                <a href="{{ route('admin.imports.index') }}" @class(['rounded-full px-3 py-1', 'bg-gray-800 text-white' => ! $status, 'bg-white text-gray-700 hover:bg-gray-50' => $status])>
                    All <span class="opacity-70">{{ $counts->sum() }}</span>
                </a>
                @foreach (\App\Models\Mongo\RawImport::STATUSES as $s)
                    <a href="{{ route('admin.imports.index', ['status' => $s]) }}" @class(['rounded-full px-3 py-1 capitalize', 'bg-gray-800 text-white' => $status === $s, 'bg-white text-gray-700 hover:bg-gray-50' => $status !== $s])>
                        {{ $s }} <span class="opacity-70">{{ $counts[$s] ?? 0 }}</span>
                    </a>
                @endforeach
            </nav>

            <div class="bg-white shadow-sm rounded-lg overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-left text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Item</th>
                            <th class="px-4 py-3">Format</th>
                            <th class="px-4 py-3">Source</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Imported</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($imports as $import)
                            <tr>
                                <td class="px-4 py-3 max-w-md">
                                    <a href="{{ route('admin.imports.show', $import->id) }}" class="font-medium text-gray-900 hover:text-indigo-600">{{ Str::limit($import->title(), 70) }}</a>
                                    @if ($import->error)
                                        <p class="text-xs text-red-600 mt-0.5">{{ Str::limit($import->error, 120) }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-gray-600 uppercase text-xs">{{ $import->format }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $import->source }}</td>
                                <td class="px-4 py-3">@include('admin.imports._status', ['status' => $import->status])</td>
                                <td class="px-4 py-3 text-gray-600 whitespace-nowrap">{{ $import->created_at?->diffForHumans() }}</td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    @if ($import->job_post_id && isset($jobSlugs[$import->job_post_id]))
                                        <a href="{{ route('jobs.show', $jobSlugs[$import->job_post_id]) }}" class="text-indigo-600 hover:underline">View job</a>
                                    @endif
                                    @if ($import->status === 'failed')
                                        <form method="POST" action="{{ route('admin.imports.retry', $import->id) }}" class="inline">
                                            @csrf
                                            <button class="ms-3 text-indigo-600 hover:underline">Retry</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">No imports{{ $status ? " with status {$status}" : '' }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $imports->links() }}</div>
        </div>
    </div>
</x-app-layout>
