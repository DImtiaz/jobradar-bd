<x-app-layout>
    <x-slot name="title">Companies</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h1 class="font-semibold text-xl text-gray-800">Companies</h1>
            <a href="{{ route('admin.companies.create') }}" class="rounded-md bg-indigo-600 px-4 py-2 text-sm text-white hover:bg-indigo-700">New company</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm rounded-lg overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-left text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Name</th>
                            <th class="px-4 py-3">Location</th>
                            <th class="px-4 py-3">Website</th>
                            <th class="px-4 py-3">Jobs</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($companies as $company)
                            <tr>
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $company->name }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $company->location }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $company->website }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $company->job_posts_count }}</td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <a href="{{ route('admin.companies.edit', $company) }}" class="text-indigo-600 hover:underline">Edit</a>
                                    <form method="POST" action="{{ route('admin.companies.destroy', $company) }}" class="inline" onsubmit="return confirm('Delete this company?')">
                                        @csrf @method('DELETE')
                                        <button class="ms-3 text-red-600 hover:underline">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-gray-500">No companies yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $companies->links() }}</div>
        </div>
    </div>
</x-app-layout>
