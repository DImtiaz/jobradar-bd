<x-app-layout>
    <x-slot name="title">Alerts turned off</x-slot>
    <div class="py-16">
        <div class="max-w-lg mx-auto px-4 bg-white rounded-lg shadow-sm p-8 text-center space-y-3">
            <h1 class="text-xl font-semibold text-gray-900">Alerts turned off</h1>
            <p class="text-gray-600">You won't get emails for “{{ $savedSearch->name }}” any more. The search itself is still saved.</p>
            <p class="text-sm"><a href="{{ route('saved-searches.index') }}" class="text-indigo-600 hover:underline">Manage saved searches</a></p>
        </div>
    </div>
</x-app-layout>
