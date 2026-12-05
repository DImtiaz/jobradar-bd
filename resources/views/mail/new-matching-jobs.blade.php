<x-mail::message>
# New jobs for “{{ $savedSearch->name }}”

{{ $jobs->count() }} new {{ Str::plural('job', $jobs->count()) }} {{ $jobs->count() === 1 ? 'matches' : 'match' }} your saved search: **{{ $savedSearch->summary() }}**

@foreach ($listed as $job)
**[{{ $job->title }}]({{ route('jobs.show', $job) }})**<br>
{{ $job->company->name }} · {{ $job->location }} · {{ $job->workModeLabel() }}@if ($salary = $job->salaryLabel()) · {{ $salary }}@endif

@endforeach
@if ($more > 0)
…and {{ $more }} more.
@endif

<x-mail::button :url="$savedSearch->searchUrl()">
See all matching jobs
</x-mail::button>

You get this email because alerts are on for this saved search.
[Turn off alerts for this search]({{ $savedSearch->unsubscribeUrl() }}) · [Manage saved searches]({{ route('saved-searches.index') }})

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
