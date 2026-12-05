<?php

namespace App\Http\Requests\Admin;

use App\Models\JobPost;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class JobPostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['is_active' => $this->boolean('is_active')]);
    }

    public function rules(): array
    {
        return [
            'company_id' => ['required', 'exists:companies,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'location' => ['required', 'string', 'max:255'],
            'work_mode' => ['required', Rule::in(array_keys(JobPost::WORK_MODES))],
            'job_type' => ['required', Rule::in(array_keys(JobPost::JOB_TYPES))],
            'salary_min' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'salary_max' => ['nullable', 'integer', 'min:0', 'max:100000000', 'gte:salary_min'],
            'currency' => ['required', 'string', 'size:3'],
            'experience_min' => ['nullable', 'integer', 'min:0', 'max:50'],
            'source' => ['nullable', 'string', 'max:50'],
            'source_url' => ['nullable', 'url', 'max:255'],
            'posted_at' => ['required', 'date'],
            'deadline' => ['nullable', 'date', 'after_or_equal:posted_at'],
            'is_active' => ['boolean'],
            'skills' => ['array'],
            'skills.*' => ['integer', 'exists:skills,id'],
        ];
    }
}
