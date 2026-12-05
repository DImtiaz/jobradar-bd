@php
    $isEdit = $job->exists;
    $field = 'w-full rounded-md border-gray-300 text-sm';
@endphp
<x-app-layout>
    <x-slot name="title">{{ $isEdit ? 'Edit job' : 'New job' }}</x-slot>
    <x-slot name="header">
        <h1 class="font-semibold text-xl text-gray-800">{{ $isEdit ? 'Edit: '.$job->title : 'New job' }}</h1>
    </x-slot>

    <div class="py-8">
        <form method="POST" action="{{ $isEdit ? route('admin.jobs.update', $job->id) : route('admin.jobs.store') }}"
              class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @csrf
            @if ($isEdit) @method('PUT') @endif

            @if ($errors->any())
                <div class="rounded-md bg-red-50 p-4 text-sm text-red-700">Please fix the errors below.</div>
            @endif

            <div class="bg-white shadow-sm rounded-lg p-6 grid gap-5 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <x-input-label for="title" value="Title" />
                    <input id="title" name="title" value="{{ old('title', $job->title) }}" required class="{{ $field }} mt-1">
                    <x-input-error :messages="$errors->get('title')" class="mt-1" />
                </div>

                <div>
                    <x-input-label for="company_id" value="Company" />
                    <select id="company_id" name="company_id" required class="{{ $field }} mt-1">
                        <option value="">Select…</option>
                        @foreach ($companies as $company)
                            <option value="{{ $company->id }}" @selected(old('company_id', $job->company_id) == $company->id)>{{ $company->name }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('company_id')" class="mt-1" />
                    <a href="{{ route('admin.companies.create') }}" class="text-xs text-indigo-600 hover:underline">+ Add company</a>
                </div>

                <div>
                    <x-input-label for="location" value="Location" />
                    <input id="location" name="location" value="{{ old('location', $job->location) }}" required placeholder="Uttara, Dhaka" class="{{ $field }} mt-1">
                    <x-input-error :messages="$errors->get('location')" class="mt-1" />
                </div>

                <div>
                    <x-input-label for="work_mode" value="Work mode" />
                    <select id="work_mode" name="work_mode" class="{{ $field }} mt-1">
                        @foreach (\App\Models\JobPost::WORK_MODES as $value => $label)
                            <option value="{{ $value }}" @selected(old('work_mode', $job->work_mode) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('work_mode')" class="mt-1" />
                </div>

                <div>
                    <x-input-label for="job_type" value="Job type" />
                    <select id="job_type" name="job_type" class="{{ $field }} mt-1">
                        @foreach (\App\Models\JobPost::JOB_TYPES as $value => $label)
                            <option value="{{ $value }}" @selected(old('job_type', $job->job_type) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('job_type')" class="mt-1" />
                </div>

                <div>
                    <x-input-label for="salary_min" value="Salary min (monthly)" />
                    <input id="salary_min" type="number" min="0" name="salary_min" value="{{ old('salary_min', $job->salary_min) }}" class="{{ $field }} mt-1">
                    <x-input-error :messages="$errors->get('salary_min')" class="mt-1" />
                </div>

                <div>
                    <x-input-label for="salary_max" value="Salary max (monthly)" />
                    <input id="salary_max" type="number" min="0" name="salary_max" value="{{ old('salary_max', $job->salary_max) }}" class="{{ $field }} mt-1">
                    <x-input-error :messages="$errors->get('salary_max')" class="mt-1" />
                </div>

                <div>
                    <x-input-label for="currency" value="Currency" />
                    <input id="currency" name="currency" maxlength="3" value="{{ old('currency', $job->currency) }}" class="{{ $field }} mt-1 uppercase">
                    <x-input-error :messages="$errors->get('currency')" class="mt-1" />
                </div>

                <div>
                    <x-input-label for="experience_min" value="Min. experience (years)" />
                    <input id="experience_min" type="number" min="0" max="50" name="experience_min" value="{{ old('experience_min', $job->experience_min) }}" class="{{ $field }} mt-1">
                    <x-input-error :messages="$errors->get('experience_min')" class="mt-1" />
                </div>

                <div>
                    <x-input-label for="posted_at" value="Posted on" />
                    <input id="posted_at" type="date" name="posted_at" value="{{ old('posted_at', $job->posted_at?->format('Y-m-d')) }}" required class="{{ $field }} mt-1">
                    <x-input-error :messages="$errors->get('posted_at')" class="mt-1" />
                </div>

                <div>
                    <x-input-label for="deadline" value="Deadline" />
                    <input id="deadline" type="date" name="deadline" value="{{ old('deadline', $job->deadline?->format('Y-m-d')) }}" class="{{ $field }} mt-1">
                    <x-input-error :messages="$errors->get('deadline')" class="mt-1" />
                </div>

                <div>
                    <x-input-label for="source" value="Source" />
                    <input id="source" name="source" value="{{ old('source', $job->source) }}" placeholder="manual, linkedin, bdjobs…" class="{{ $field }} mt-1">
                    <x-input-error :messages="$errors->get('source')" class="mt-1" />
                </div>

                <div>
                    <x-input-label for="source_url" value="Source URL" />
                    <input id="source_url" type="url" name="source_url" value="{{ old('source_url', $job->source_url) }}" class="{{ $field }} mt-1">
                    <x-input-error :messages="$errors->get('source_url')" class="mt-1" />
                </div>

                <div class="sm:col-span-2">
                    <x-input-label for="description" value="Description" />
                    <textarea id="description" name="description" rows="10" required class="{{ $field }} mt-1">{{ old('description', $job->description) }}</textarea>
                    <x-input-error :messages="$errors->get('description')" class="mt-1" />
                </div>

                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $job->is_active)) class="rounded border-gray-300 text-indigo-600">
                    Active (visible to the public)
                </label>
            </div>

            <div class="bg-white shadow-sm rounded-lg p-6">
                <h2 class="font-medium text-gray-800 mb-3">Skills</h2>
                <x-input-error :messages="$errors->get('skills.*')" class="mb-2" />
                <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($skillsByCategory as $category => $skills)
                        <fieldset>
                            <legend class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-2">{{ $category }}</legend>
                            <div class="space-y-1">
                                @foreach ($skills as $skill)
                                    <label class="flex items-center gap-2 text-sm">
                                        <input type="checkbox" name="skills[]" value="{{ $skill->id }}" @checked(in_array($skill->id, array_map('intval', $selectedSkills)))
                                               class="rounded border-gray-300 text-indigo-600">
                                        {{ $skill->name }}
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>
            </div>

            <div class="flex items-center gap-3">
                <x-primary-button>{{ $isEdit ? 'Save changes' : 'Create job' }}</x-primary-button>
                <a href="{{ route('admin.jobs.index') }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
            </div>
        </form>
    </div>
</x-app-layout>
