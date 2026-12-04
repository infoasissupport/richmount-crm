<?php

namespace App\Http\Requests\Project;

use App\Models\WorkCompletionCertificate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompleteWorkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('projects.edit') ?? false;
    }

    public function rules(): array
    {
        $photo = ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:10240'];

        return [
            'completion_date' => ['required', 'date'],
            'certificate_date' => ['nullable', 'date'],
            'work_description' => ['required', 'string', 'max:3000'],

            // Work Completion Report header
            'property' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'work_summary' => ['nullable', 'string', 'max:500'],
            'job_types' => ['nullable', 'array'],
            'job_types.*' => ['string', Rule::in(array_keys(WorkCompletionCertificate::JOB_TYPES))],
            'job_type_other' => ['nullable', 'string', 'max:100'],

            // Inspection check points
            'checklist' => ['nullable', 'array'],
            'checklist.*.answer' => ['nullable', Rule::in(['yes', 'no', 'na'])],
            'checklist.*.comment' => ['nullable', 'string', 'max:255'],

            'scope_items' => ['nullable', 'array', 'max:30'],
            'scope_items.*' => ['nullable', 'string', 'max:500'],
            'inspector_comments' => ['nullable', 'string', 'max:2000'],

            // Signatories
            'rm_representative_name' => ['nullable', 'string', 'max:150'],
            'rm_manager_name' => ['nullable', 'string', 'max:150'],
            'client_representative_name' => ['nullable', 'string', 'max:150'],
            'client_representative_title' => ['nullable', 'string', 'max:150'],
            'client_manager_name' => ['nullable', 'string', 'max:150'],

            // Site photos: a plain grid, or before / after pairs
            'photo_layout' => ['nullable', Rule::in(['grid', 'before_after'])],
            'photos' => ['nullable', 'array', 'max:60'],
            'photos.*' => $photo,
            'photo_pairs' => ['nullable', 'array', 'max:30'],
            'photo_pairs.*.before' => $photo,
            'photo_pairs.*.after' => $photo,
            'photo_pairs.*.caption' => ['nullable', 'string', 'max:150'],

            'retention_pct' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'retention_amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'project_documents' => ['nullable', 'array'],
            'project_documents.*' => ['file', 'mimes:pdf,png,jpg,jpeg,dwg,xls,xlsx,doc,docx', 'max:20480'],
        ];
    }
}
