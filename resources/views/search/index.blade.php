@php
    $selectedSkills = $filters['skills'] ?? [];
    // Keep selected skills visible even if they fell out of the top buckets.
    $skillFacet = $result['facets']['skills'] ?? [];
    foreach ($selectedSkills as $s) { $skillFacet[$s] ??= 0; }
    $radio = 'border-gray-300 text-indigo-600';
    $anyFilter = $filters !== [] && array_keys($filters) !== ['sort'];
@endphp
<x-app-layout>
    <x-slot name="title">{{ $q !== '' ? "Search: {$q}" : 'Search jobs' }}</x-slot>

    <form method="GET" action="{{ route('search') }}" id="search-form">
        <div class="bg-white shadow">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 flex flex-col sm:flex-row gap-3">
                <input type="search" name="q" value="{{ $q }}" autofocus placeholder="Job title, skill or company… e.g. laravel remote"
                       class="flex-1 rounded-md border-gray-300 focus:border-indigo-500 focus:ring-indigo-500">
                <select name="sort" onchange="this.form.submit()" class="rounded-md border-gray-300 text-sm">
                    @foreach ($sorts as $value => $label)
                        <option value="{{ $value }}" @selected($result['sort'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <x-primary-button class="justify-center">Search</x-primary-button>
            </div>
        </div>

        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 grid gap-6 lg:grid-cols-4">
            <aside class="space-y-6 text-sm lg:col-span-1">
                @if ($trending !== [])
                    <div class="bg-white rounded-lg shadow-sm p-4">
                        <h2 class="font-semibold text-gray-800 mb-2">Trending searches</h2>
                        <ol class="space-y-1">
                            @foreach ($trending as $term => $count)
                                <li class="flex items-center gap-2">
                                    <span class="w-4 text-right text-xs text-gray-400">{{ $loop->iteration }}</span>
                                    <a href="{{ route('search', ['q' => $term]) }}" class="flex-1 truncate text-indigo-600 hover:underline">{{ $term }}</a>
                                    <span class="text-xs text-gray-500">{{ $count }}</span>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                @endif

                <div class="flex items-center justify-between">
                    <h2 class="font-semibold text-gray-800">Filters</h2>
                    @if ($anyFilter)
                        <a href="{{ route('search', array_filter(['q' => $q])) }}" class="text-indigo-600 hover:underline">Clear all</a>
                    @endif
                </div>

                @foreach (['work_mode' => ['Work mode', $workModes], 'job_type' => ['Job type', $jobTypes]] as $name => [$heading, $labels])
                    <fieldset>
                        <legend class="font-medium text-gray-700 mb-2">{{ $heading }}</legend>
                        <label class="flex items-center gap-2 py-0.5">
                            <input type="radio" name="{{ $name }}" value="" @checked(! isset($filters[$name])) onchange="this.form.submit()" class="{{ $radio }}"> Any
                        </label>
                        @foreach ($labels as $value => $label)
                            @php($count = $result['facets'][$name][$value] ?? 0)
                            <label @class(['flex items-center gap-2 py-0.5', 'text-gray-400' => $count === 0 && ($filters[$name] ?? null) !== $value])>
                                <input type="radio" name="{{ $name }}" value="{{ $value }}" @checked(($filters[$name] ?? null) === $value) onchange="this.form.submit()" class="{{ $radio }}">
                                <span class="flex-1">{{ $label }}</span>
                                <span class="text-xs text-gray-500">{{ $count }}</span>
                            </label>
                        @endforeach
                    </fieldset>
                @endforeach

                <fieldset>
                    <legend class="font-medium text-gray-700 mb-2">Monthly salary (BDT)</legend>
                    <div class="flex items-center gap-2">
                        <input type="number" name="salary_min" min="0" step="5000" value="{{ $filters['salary_min'] ?? '' }}" placeholder="Min" class="w-full rounded-md border-gray-300 text-sm">
                        <span class="text-gray-400">–</span>
                        <input type="number" name="salary_max" min="0" step="5000" value="{{ $filters['salary_max'] ?? '' }}" placeholder="Max" class="w-full rounded-md border-gray-300 text-sm">
                    </div>
                    <button class="mt-2 text-indigo-600 hover:underline">Apply</button>
                </fieldset>

                <fieldset>
                    <legend class="font-medium text-gray-700 mb-2">Skills <span class="font-normal text-gray-400">(all selected must match)</span></legend>
                    <div class="max-h-72 overflow-y-auto pr-1">
                        @foreach ($skillFacet as $skill => $count)
                            <label class="flex items-center gap-2 py-0.5">
                                <input type="checkbox" name="skills[]" value="{{ $skill }}" @checked(in_array($skill, $selectedSkills, true)) onchange="this.form.submit()" class="rounded {{ $radio }}">
                                <span class="flex-1">{{ $skill }}</span>
                                <span class="text-xs text-gray-500">{{ $count }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <fieldset>
                    <legend class="font-medium text-gray-700 mb-2">Location</legend>
                    <select name="location" onchange="this.form.submit()" class="w-full rounded-md border-gray-300 text-sm">
                        <option value="">Anywhere</option>
                        @php($locations = $result['facets']['location'] ?? [])
                        @if (isset($filters['location'])) @php($locations[$filters['location']] ??= 0) @endif
                        @foreach ($locations as $location => $count)
                            <option value="{{ $location }}" @selected(($filters['location'] ?? null) === $location)>{{ $location }} ({{ $count }})</option>
                        @endforeach
                    </select>
                </fieldset>
            </aside>

            <section class="lg:col-span-3 space-y-4">
                {{-- Save-search lives in its own form, so it sits outside the search form via the form attribute. --}}
                @auth
                    <div x-data="{ open: false }" class="bg-white rounded-lg shadow-sm p-4">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm text-gray-600">Want an email when new jobs match this search?</p>
                            <button type="button" @click="open = ! open" class="shrink-0 rounded-md border border-indigo-200 px-3 py-1.5 text-sm text-indigo-700 hover:bg-indigo-50">Save this search</button>
                        </div>
                        <div x-show="open" x-cloak class="mt-3 flex flex-wrap items-end gap-3">
                            <div class="flex-1 min-w-48">
                                <label for="saved-name" class="block text-xs text-gray-500">Name</label>
                                <input id="saved-name" form="save-search-form" name="name" maxlength="100" value="{{ $q !== '' ? $q : 'All jobs' }}" class="mt-1 w-full rounded-md border-gray-300 text-sm">
                            </div>
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" form="save-search-form" name="notify" value="1" checked class="rounded border-gray-300 text-indigo-600"> Email me new matches
                            </label>
                            <button form="save-search-form" class="rounded-md bg-indigo-600 px-4 py-2 text-sm text-white hover:bg-indigo-700">Save</button>
                        </div>
                        <x-input-error :messages="$errors->get('name')" class="mt-2" />
                    </div>
                @else
                    <p class="text-sm text-gray-600"><a href="{{ route('login') }}" class="text-indigo-600 hover:underline">Log in</a> to save this search and get email alerts for new matches.</p>
                @endauth

                @if ($result['degraded'] ?? false)
                    <div role="status" class="rounded-md bg-amber-50 px-4 py-3 text-sm text-amber-800">
                        Search is running in basic mode right now: results match exact words only, without typo tolerance or relevance ranking.
                    </div>
                @endif

                <p class="text-sm text-gray-600">
                    <span class="font-semibold text-gray-900">{{ number_format($result['total']) }}</span>
                    {{ Str::plural('job', $result['total']) }}{{ $q !== '' ? ' for “'.$q.'”' : '' }}
                    <span class="text-gray-400">· {{ $result['time_ms'] }} ms</span>
                    @if (config('app.debug'))
                        <span @class(['ms-1 rounded px-1.5 py-0.5 text-xs font-medium', 'bg-emerald-100 text-emerald-800' => $result['cache_hit'], 'bg-gray-100 text-gray-500' => ! $result['cache_hit']])
                              title="Search result cache (shown when APP_DEBUG=true)">{{ $result['cache_hit'] ? 'cached' : 'live' }}</span>
                    @endif
                </p>

                @forelse ($jobs as $hit)
                    <article class="bg-white rounded-lg shadow-sm p-5">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <h3 class="text-lg font-semibold text-gray-900 [&_mark]:bg-yellow-100 [&_mark]:text-inherit">
                                    <a href="{{ route('jobs.show', $hit['slug']) }}" class="hover:text-indigo-600">{!! $hit['highlight']['title'] ?? e($hit['title']) !!}</a>
                                </h3>
                                <p class="text-sm text-gray-600">{{ $hit['company'] }} · {{ $hit['location'] }}</p>
                            </div>
                            <span class="shrink-0 text-xs text-gray-500">{{ \Illuminate\Support\Carbon::parse($hit['posted_at'])->diffForHumans() }}</span>
                        </div>

                        @if ($hit['highlight']['description'])
                            <p class="mt-2 text-sm text-gray-600 [&_mark]:bg-yellow-100 [&_mark]:text-inherit">… {!! implode(' … ', $hit['highlight']['description']) !!} …</p>
                        @endif

                        <div class="mt-3 flex flex-wrap gap-2 text-xs">
                            <span class="rounded-full bg-indigo-50 text-indigo-700 px-2 py-0.5">{{ $workModes[$hit['work_mode']] ?? $hit['work_mode'] }}</span>
                            <span class="rounded-full bg-gray-100 text-gray-700 px-2 py-0.5">{{ $jobTypes[$hit['job_type']] ?? $hit['job_type'] }}</span>
                            @if ($hit['salary_min'] || $hit['salary_max'])
                                <span class="rounded-full bg-green-50 text-green-700 px-2 py-0.5">
                                    BDT {{ collect([$hit['salary_min'], $hit['salary_max']])->filter()->unique()->map(fn ($v) => number_format($v))->implode(' – ') }}
                                </span>
                            @endif
                            @if ($hit['experience_min'])
                                <span class="rounded-full bg-amber-50 text-amber-700 px-2 py-0.5">{{ $hit['experience_min'] }}+ yrs</span>
                            @endif
                        </div>

                        <div class="mt-3 flex flex-wrap gap-1.5">
                            @foreach ($hit['skills'] as $skill)
                                <span @class(['text-xs rounded px-1.5 py-0.5 border', 'border-indigo-300 bg-indigo-50 text-indigo-700' => in_array($skill, $selectedSkills, true), 'border-gray-200 text-gray-600' => ! in_array($skill, $selectedSkills, true)])>{{ $skill }}</span>
                            @endforeach
                        </div>
                    </article>
                @empty
                    <div class="bg-white rounded-lg p-10 text-center text-gray-500">
                        No jobs match. Try fewer filters or a different keyword.
                    </div>
                @endforelse

                <div>{{ $jobs->links() }}</div>
            </section>
        </div>
    </form>

    @auth
        <form id="save-search-form" method="POST" action="{{ route('saved-searches.store') }}" class="hidden">
            @csrf
            <input type="hidden" name="q" value="{{ $q }}">
            @foreach (collect($filters)->except('sort') as $key => $value)
                @foreach ((array) $value as $v)
                    <input type="hidden" name="filters[{{ $key }}]{{ is_array($value) ? '[]' : '' }}" value="{{ $v }}">
                @endforeach
            @endforeach
        </form>
    @endauth
</x-app-layout>
