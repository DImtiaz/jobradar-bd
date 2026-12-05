<x-app-layout>
    <x-slot name="title">Search insights</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="font-semibold text-xl text-gray-800">Search insights</h1>
            <nav class="flex gap-2 text-sm">
                @foreach ($ranges as $value => $label)
                    <a href="{{ route('admin.insights', ['days' => $value]) }}" @class(['rounded-full px-3 py-1', 'bg-gray-800 text-white' => $days === $value, 'bg-gray-100 text-gray-700 hover:bg-gray-200' => $days !== $value])>{{ $label }}</a>
                @endforeach
            </nav>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    ['Searches', number_format($summary['searches'])],
                    ['Cache hit rate', $summary['hit_rate'] === null ? '—' : $summary['hit_rate'].'%'],
                    ['Avg. response', $summary['avg_ms'] === null ? '—' : $summary['avg_ms'].' ms'],
                    ['Zero-result searches', number_format($summary['zero_results'])],
                ] as [$label, $value])
                    <div class="bg-white shadow-sm rounded-lg p-5">
                        <p class="text-sm text-gray-500">{{ $label }}</p>
                        <p class="mt-1 text-2xl font-semibold text-gray-900 tabular-nums">{{ $value }}</p>
                    </div>
                @endforeach
            </div>

            <div class="grid gap-6 lg:grid-cols-2">
                @foreach ([['Top queries', $top, 'Nobody has searched yet in this period.'], ['Queries with zero results', $zero, 'Every search found something.']] as [$heading, $rows, $empty])
                    <section class="bg-white shadow-sm rounded-lg overflow-hidden">
                        <h2 class="px-5 pt-5 font-medium text-gray-800">{{ $heading }}</h2>
                        @if ($loop->last)
                            <p class="px-5 text-xs text-gray-500">Jobs people look for that we don't have yet.</p>
                        @endif
                        <table class="mt-3 min-w-full text-sm">
                            <thead class="bg-gray-50 text-left text-gray-500">
                                <tr>
                                    <th class="px-5 py-2">Query</th>
                                    <th class="px-5 py-2 text-right">Searches</th>
                                    @unless ($loop->last)<th class="px-5 py-2 text-right">Avg. results</th>@endunless
                                    <th class="px-5 py-2 text-right">Last seen</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse ($rows as $row)
                                    <tr>
                                        <td class="px-5 py-2"><a href="{{ route('search', ['q' => $row['term']]) }}" class="text-indigo-600 hover:underline">{{ $row['term'] }}</a></td>
                                        <td class="px-5 py-2 text-right tabular-nums">{{ $row['count'] }}</td>
                                        @unless ($loop->parent->last)<td class="px-5 py-2 text-right tabular-nums">{{ $row['avg_results'] }}</td>@endunless
                                        <td class="px-5 py-2 text-right text-gray-500 whitespace-nowrap">{{ $row['last_seen']->diffForHumans() }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="px-5 py-6 text-center text-gray-500">{{ $empty }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </section>
                @endforeach
            </div>
        </div>
    </div>
</x-app-layout>
