<?php

namespace App\Http\Requests\Lead;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class UpdateLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        $lead = $this->route('lead');

        return $lead !== null && ($this->user()?->can('update', $lead) ?? false);
    }

    protected function prepareForValidation(): void
    {
        StoreLeadRequest::normalizeDefaults($this, applyMissingDefaults: false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'lead_date' => ['nullable', 'date'],
            'company_name' => ['required', 'string', 'max:120'],
            'rfq_number' => ['nullable', 'string', 'max:50'],
            'subject' => ['required', 'string', 'max:150'],
            'contact_person' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:100'],
            'estimated_value' => ['nullable', 'numeric', 'min:0'],
            'department' => ['nullable', 'string', 'max:50'],
            'source' => ['nullable', 'string', 'max:50'],
            'branch_id' => ['required', 'exists:branches,id', function (string $attribute, mixed $value, Closure $fail): void {
                if (! $this->user()?->canAccessBranch($value)) {
                    $fail('You can only move a lead to a branch you work in.');
                }
            }],
            'assigned_engineer_id' => ['nullable', 'exists:users,id'],
            'status' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'attachments' => ['nullable', 'array'],
            'attachments.*' => ['file', 'max:20480'],
        ];
    }
}
