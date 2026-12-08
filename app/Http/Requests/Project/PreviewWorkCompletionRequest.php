<?php

namespace App\Http\Requests\Project;

/**
 * The Work Completion Report form, rendered as a PDF without saving. wcc_id names the issued report being edited.
 */
class PreviewWorkCompletionRequest extends CompleteWorkRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'wcc_id' => ['nullable', 'integer', 'exists:work_completion_certificates,id'],
        ];
    }
}
