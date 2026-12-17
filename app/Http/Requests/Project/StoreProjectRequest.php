<?php

namespace App\Http\Requests\Project;

use App\Models\Quotation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('projects.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'client_name' => ['required', 'string', 'max:150'],
            'branch_id' => ['required', 'exists:branches,id'],
            'lead_id' => ['nullable', 'exists:leads,id'],
            'quotation_id' => ['nullable', 'exists:quotations,id'],
            'engineer_id' => ['nullable', 'exists:users,id'],
            'contract_value' => ['required', 'numeric', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'expected_end_date' => ['nullable', 'date'],
            // the builder's Work Authorization: with "Purchase Order received" all four PO details are mandatory
            'work_authorization' => ['nullable', Rule::in(['po_received', 'email_approved', 'po_pending'])],
            'client_po_number' => ['nullable', 'required_if:work_authorization,po_received', 'string', 'max:100'],
            'client_po_date' => ['nullable', 'required_if:work_authorization,po_received', 'date'],
            'client_po_amount' => ['nullable', 'required_if:work_authorization,po_received', 'numeric', $this->input('work_authorization') === 'po_received' ? 'gt:0' : 'min:0'],
            'po_file' => ['nullable', 'required_if:work_authorization,po_received', 'file', 'mimes:pdf,png,jpg,jpeg', 'max:20480'],
            'project_documents' => ['nullable', 'array'],
            'project_documents.*' => ['file', 'mimes:pdf,png,jpg,jpeg,dwg,xls,xlsx,doc,docx', 'max:20480'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'client_po_number.required_if' => 'Please enter the PO number (Purchase Order received).',
            'client_po_date.required_if' => 'Please enter the PO date (Purchase Order received).',
            'client_po_amount.required_if' => 'Please enter the PO value (Purchase Order received).',
            'client_po_amount.gt' => 'Please enter the PO value (Purchase Order received).',
            'po_file.required_if' => 'Please attach the PO document (Purchase Order received).',
        ];
    }

    protected function prepareForValidation(): void
    {
        // without a PO number the date and value mean nothing, unless the PO is said to be received (then they are checked)
        if (! $this->filled('client_po_number') && $this->input('work_authorization') !== 'po_received') {
            $this->merge([
                'client_po_date' => null,
                'client_po_amount' => 0,
            ]);
        }

        $quotationId = $this->input('quotation_id');
        if (! $quotationId || ! ctype_digit((string) $quotationId)) {
            return;
        }

        $quotation = Quotation::with('lead')->find((int) $quotationId);
        if (! $quotation) {
            return;
        }

        $this->merge([
            'lead_id' => $quotation->lead_id,
            'branch_id' => $quotation->branch_id,
            'client_name' => $quotation->lead?->company_name ?? 'Customer',
            'contract_value' => $quotation->subtotal,
        ]);
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('quotation_id') || ! $this->filled('quotation_id')) {
                    return;
                }

                $quotation = Quotation::find($this->integer('quotation_id'));
                if (! $quotation || $quotation->status !== 'awarded') {
                    $validator->errors()->add('quotation_id', 'Only awarded quotations can be used to create a project.');

                    return;
                }

                if ($quotation->project()->exists()) {
                    $validator->errors()->add('quotation_id', 'A project has already been created for this quotation.');
                }
            },
        ];
    }
}
