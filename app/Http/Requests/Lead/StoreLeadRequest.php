<?php

namespace App\Http\Requests\Lead;

use Illuminate\Foundation\Http\FormRequest;

class StoreLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('leads.create') ?? false;
    }

    protected function prepareForValidation(): void
    {
        static::normalizeDefaults($this, applyMissingDefaults: true);
    }

    /**
     * Normalize non-nullable lead columns so blank form inputs (converted to null
     * by ConvertEmptyStringsToNull) never trigger DB NOT NULL constraint errors.
     */
    public static function normalizeDefaults(FormRequest $request, bool $applyMissingDefaults = false): void
    {
        $updates = [];

        if ($applyMissingDefaults || $request->exists('estimated_value')) {
            $val = $request->input('estimated_value');
            if ($val === null || $val === '') {
                $updates['estimated_value'] = 0;
            }
        }

        foreach (['department' => 'construction', 'source' => 'Website'] as $field => $default) {
            if (($applyMissingDefaults && ! $request->filled($field)) || ($request->exists($field) && ! $request->filled($field))) {
                $updates[$field] = $default;
            }
        }

        if ($updates !== []) {
            $request->merge($updates);
        }
    }

    public function rules(): array
    {
        return [
            'lead_date' => ['nullable', 'date'],
            'company_name' => ['required', 'string', 'max:120'],
            'rfq_number' => ['nullable', 'string', 'max:50'],
            'subject' => ['nullable', 'string', 'max:150'],
            'contact_person' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:100'],
            'estimated_value' => ['nullable', 'numeric', 'min:0'],
            'department' => ['nullable', 'string', 'max:50'],
            'source' => ['nullable', 'string', 'max:50'],
            'branch_id' => ['required', 'exists:branches,id'],
            'assigned_engineer_id' => ['nullable', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'attachments' => ['nullable', 'array'],
            'attachments.*' => ['file', 'max:20480'], // 20MB max
            'save_as_draft' => ['nullable'],
        ];
    }
}
