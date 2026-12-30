<?php

namespace App\Http\Requests\Expense;

class UpdateExpenseRequest extends StoreExpenseRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('expense')) ?? false;
    }

    /**
     * The saved receipt is kept, so a file is only needed to replace it.
     */
    public function rules(): array
    {
        return ['receipt' => ['nullable', 'file', 'max:20480']] + parent::rules();
    }
}
