@php($isEdit = $company->exists)
<x-app-layout>
    <x-slot name="title">{{ $isEdit ? 'Edit company' : 'New company' }}</x-slot>
    <x-slot name="header">
        <h1 class="font-semibold text-xl text-gray-800">{{ $isEdit ? 'Edit: '.$company->name : 'New company' }}</h1>
    </x-slot>

    <div class="py-8">
        <form method="POST" action="{{ $isEdit ? route('admin.companies.update', $company) : route('admin.companies.store') }}"
              class="max-w-xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @csrf
            @if ($isEdit) @method('PUT') @endif

            <div class="bg-white shadow-sm rounded-lg p-6 space-y-5">
                @foreach (['name' => 'Name', 'location' => 'Location', 'website' => 'Website'] as $name => $label)
                    <div>
                        <x-input-label :for="$name" :value="$label" />
                        <input id="{{ $name }}" name="{{ $name }}" type="{{ $name === 'website' ? 'url' : 'text' }}"
                               value="{{ old($name, $company->$name) }}" @required($name === 'name')
                               class="w-full rounded-md border-gray-300 text-sm mt-1">
                        <x-input-error :messages="$errors->get($name)" class="mt-1" />
                    </div>
                @endforeach
            </div>

            <div class="flex items-center gap-3">
                <x-primary-button>{{ $isEdit ? 'Save changes' : 'Create company' }}</x-primary-button>
                <a href="{{ route('admin.companies.index') }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
            </div>
        </form>
    </div>
</x-app-layout>
