<x-app-layout>
    <x-slot name="title">Saved searches</x-slot>
    <x-slot name="header">
        <h1 class="font-semibold text-xl text-gray-800">Saved searches</h1>
        <p class="text-sm text-gray-500 mt-1">With alerts on, we check every hour and email you new jobs that match.</p>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            @forelse ($savedSearches as $saved)
                <div class="bg-white rounded-lg shadow-sm p-5">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="min-w-0">
                            <a href="{{ $saved->searchUrl() }}" class="font-semibold text-gray-900 hover:text-indigo-600">{{ $saved->name }}</a>
                            <p class="text-sm text-gray-600 mt-0.5">{{ $saved->summary() }}</p>
                            <p class="text-xs text-gray-400 mt-1">
                                Saved {{ $saved->created_at->diffForHumans() }}
                                @if ($saved->notify && $saved->last_notified_at)
                                    · last checked {{ $saved->last_notified_at->diffForHumans() }}
                                @endif
                            </p>
                        </div>
                        <div class="flex items-center gap-3 text-sm">
                            <form method="POST" action="{{ route('saved-searches.update', $saved) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="notify" value="{{ $saved->notify ? 0 : 1 }}">
                                <button @class(['rounded-full px-3 py-1', 'bg-green-50 text-green-700 hover:bg-green-100' => $saved->notify, 'bg-gray-100 text-gray-600 hover:bg-gray-200' => ! $saved->notify])
                                        title="{{ $saved->notify ? 'Turn email alerts off' : 'Turn email alerts on' }}">
                                    Alerts {{ $saved->notify ? 'on' : 'off' }}
                                </button>
                            </form>
                            <a href="{{ $saved->searchUrl() }}" class="text-indigo-600 hover:underline">Run</a>
                            <form method="POST" action="{{ route('saved-searches.destroy', $saved) }}" onsubmit="return confirm('Delete this saved search?')">
                                @csrf @method('DELETE')
                                <button class="text-red-600 hover:underline">Delete</button>
                            </form>
                        </div>
                    </div>
                </div>
            @empty
                <div class="bg-white rounded-lg p-10 text-center text-gray-500">
                    No saved searches yet. Run a <a href="{{ route('search') }}" class="text-indigo-600 hover:underline">search</a> and choose “Save this search”.
                </div>
            @endforelse
        </div>
    </div>
</x-app-layout>
