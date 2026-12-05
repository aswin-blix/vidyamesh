<?php

namespace App\Platform\Approvals\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateWorkflowRequest extends FormRequest
{
    private const AMOUNT = 'regex:/^\d{1,12}(\.\d{1,2})?$/';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'is_active' => ['required', 'boolean'],
            'min_amount' => ['nullable', 'string', self::AMOUNT],
            'steps' => ['present', 'array', 'max:5'],
            'steps.*.role' => ['nullable', 'string', 'size:26', 'required_without:steps.*.person'],
            'steps.*.person' => ['nullable', 'string', 'size:26', 'required_without:steps.*.role', 'prohibits:steps.*.role'],
            'steps.*.min_amount' => ['nullable', 'string', self::AMOUNT],
            'steps.*.escalate_after_hours' => ['nullable', 'integer', 'between:1,720', 'required_with:steps.*.escalate_to'],
            'steps.*.escalate_to' => ['nullable', 'string', 'size:26', 'required_with:steps.*.escalate_after_hours'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'steps.*.role.required_without' => __('approvals.step_needs_approver'),
            'steps.*.person.required_without' => __('approvals.step_needs_approver'),
        ];
    }
}
