<?php

namespace App\Http\Requests\Project;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordClientPoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('projects.open') ?? false;
    }

    /**
     * Every field is mandatory. The signed PO copy may be left out only when the project already has one
     * (re-recording a PO keeps the stored copy unless a new one is attached).
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $project = $this->route('project');
        $hasStoredCopy = $project instanceof Project && filled($project->client_po_file);

        return [
            'client_po_number' => ['required', 'string', 'max:100'],
            'client_po_date' => ['required', 'date'],
            'client_po_amount' => ['required', 'numeric', 'gt:0'],
            'po_file' => [Rule::requiredIf(! $hasStoredCopy), 'nullable', 'file', 'mimes:pdf,png,jpg,jpeg', 'max:20480'], // max 20MB
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'client_po_amount.required' => 'Enter the PO amount.',
            'client_po_amount.gt' => 'The PO amount must be more than zero.',
            'po_file.required' => 'Attach the signed PO copy.',
            'po_file.mimes' => 'The signed PO copy must be a PDF, PNG or JPG file.',
        ];
    }
}
