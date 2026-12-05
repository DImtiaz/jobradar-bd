<x-app-layout>
    <x-slot name="title">Import</x-slot>
    <x-slot name="header">
        <a href="{{ route('admin.imports.index') }}" class="text-sm text-indigo-600 hover:underline">&larr; Imports</a>
        <div class="mt-2 flex items-center gap-3">
            <h1 class="font-semibold text-xl text-gray-800">{{ $import->title() }}</h1>
            @include('admin.imports._status', ['status' => $import->status])
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid gap-6 lg:grid-cols-2">
            <section class="bg-white shadow-sm rounded-lg p-6">
                <h2 class="font-medium text-gray-800 mb-3">Raw ({{ strtoupper($import->format) }})</h2>
                <pre class="whitespace-pre-wrap break-words text-xs bg-gray-50 rounded p-3 max-h-[36rem] overflow-y-auto">{{ $import->raw_text }}</pre>
            </section>

            <section class="space-y-6">
                <div class="bg-white shadow-sm rounded-lg p-6 text-sm space-y-2">
                    <p><span class="text-gray-500">Source:</span> {{ $import->source }}</p>
                    <p><span class="text-gray-500">Parse method:</span> {{ $import->parse_method ?? '—' }}</p>
                    <p><span class="text-gray-500">Attempts:</span> {{ $import->attempts ?? 0 }}</p>
                    <p><span class="text-gray-500">Imported:</span> {{ $import->created_at?->format('j M Y H:i') }}</p>
                    @if ($import->ai_error)
                        <p class="text-amber-800 bg-amber-50 rounded p-2">{{ $import->ai_error }}</p>
                    @endif
                    @if ($import->error)
                        <p class="text-red-700 bg-red-50 rounded p-2">{{ $import->error }}</p>
                    @endif
                    @if ($import->unknown_skills)
                        <p><span class="text-gray-500">Skills not in the skills table (not attached):</span> {{ implode(', ', $import->unknown_skills) }}</p>
                    @endif
                    <div class="flex gap-3 pt-2">
                        @if ($job)
                            <a href="{{ route('jobs.show', $job) }}" class="text-indigo-600 hover:underline">View job</a>
                            <a href="{{ route('admin.jobs.edit', $job->id) }}" class="text-indigo-600 hover:underline">Edit job</a>
                        @endif
                    </div>
                    @if ($import->status === 'failed')
                        <form method="POST" action="{{ route('admin.imports.retry', $import->id) }}" class="flex flex-wrap items-end gap-3 border-t pt-4">
                            @csrf
                            <div>
                                <x-input-label for="default_company_id" value="Default company for the retry" />
                                <select id="default_company_id" name="default_company_id" class="mt-1 rounded-md border-gray-300 text-sm">
                                    <option value="">Keep current ({{ $companies->firstWhere('id', $import->default_company_id)?->name ?? 'none' }})</option>
                                    @foreach ($companies as $company)
                                        <option value="{{ $company->id }}">{{ $company->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <x-primary-button>Retry</x-primary-button>
                        </form>
                    @endif
                </div>

                <div class="bg-white shadow-sm rounded-lg p-6">
                    <h2 class="font-medium text-gray-800 mb-3">Parsed</h2>
                    @if ($import->parsed)
                        <dl class="text-sm grid grid-cols-3 gap-x-4 gap-y-1">
                            @foreach ($import->parsed as $field => $value)
                                @continue($field === 'description')
                                <dt class="text-gray-500">{{ $field }}</dt>
                                <dd class="col-span-2 break-words">{{ is_array($value) ? implode(', ', $value) : $value }}</dd>
                            @endforeach
                        </dl>
                    @else
                        <p class="text-sm text-gray-500">Not parsed yet.</p>
                    @endif
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
