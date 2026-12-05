<x-app-layout>
    <x-slot name="title">New import</x-slot>
    <x-slot name="header"><h1 class="font-semibold text-xl text-gray-800">New import</h1></x-slot>

    <div class="py-8">
        <form method="POST" action="{{ route('admin.imports.store') }}" enctype="multipart/form-data"
              x-data="{ mode: '{{ old('mode', 'paste') }}' }" class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @csrf
            <input type="hidden" name="mode" :value="mode">

            <div class="flex gap-2 text-sm">
                <button type="button" @click="mode = 'paste'" :class="mode === 'paste' ? 'bg-gray-800 text-white' : 'bg-white text-gray-700'" class="rounded-md px-4 py-2 shadow-sm">Paste text</button>
                <button type="button" @click="mode = 'file'" :class="mode === 'file' ? 'bg-gray-800 text-white' : 'bg-white text-gray-700'" class="rounded-md px-4 py-2 shadow-sm">Upload JSON / CSV</button>
            </div>

            <div class="bg-white shadow-sm rounded-lg p-6 space-y-4">
                <div x-show="mode === 'paste'">
                    <x-input-label for="raw_text" value="Job post text" />
                    <textarea id="raw_text" name="raw_text" rows="16" :disabled="mode !== 'paste'"
                              class="mt-1 w-full rounded-md border-gray-300 font-mono text-sm"
                              placeholder="Senior PHP Developer at Padma Softworks&#10;Location: Uttara, Dhaka&#10;Job type: Full time&#10;&#10;We are looking for…">{{ old('raw_text') }}</textarea>
                    <p class="mt-1 text-xs text-gray-500">Paste one post, or several separated by a line with only <code>---</code>. The first line is read as the title (“Title at Company” also sets the company); labelled lines like <code>Company:</code>, <code>Location:</code>, <code>Job type:</code>, <code>Deadline:</code> fill those fields.</p>
                    <x-input-error :messages="$errors->get('raw_text')" class="mt-1" />
                </div>

                <div x-show="mode === 'file'" x-cloak>
                    <x-input-label for="file" value="JSON or CSV file (max 5 MB, 500 items)" />
                    <input id="file" type="file" name="file" accept=".json,.csv,text/csv,application/json" :disabled="mode !== 'file'" class="mt-1 block text-sm">
                    <p class="mt-1 text-xs text-gray-500">JSON: an array of objects in the same shape as <code>storage/app/seed/jobs.json</code>. CSV: a header row with columns such as <code>title, company, location, work_mode, job_type, salary_min, salary_max, experience_min, skills, posted_at, description</code> (skills separated by commas or semicolons).</p>
                    <x-input-error :messages="$errors->get('file')" class="mt-1" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <x-input-label for="default_company_id" value="Default company (when the post doesn't name one)" />
                        <select id="default_company_id" name="default_company_id" class="mt-1 w-full rounded-md border-gray-300 text-sm">
                            <option value="">None</option>
                            @foreach ($companies as $company)
                                <option value="{{ $company->id }}" @selected(old('default_company_id') == $company->id)>{{ $company->name }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('default_company_id')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="source" value="Source" />
                        <input id="source" name="source" value="{{ old('source') }}" placeholder="linkedin, bdjobs, manual…" class="mt-1 w-full rounded-md border-gray-300 text-sm">
                        <x-input-error :messages="$errors->get('source')" class="mt-1" />
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-3">
                <x-primary-button>Import</x-primary-button>
                <a href="{{ route('admin.imports.index') }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
            </div>
        </form>
    </div>
</x-app-layout>
