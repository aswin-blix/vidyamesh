<?php

namespace App\Modules\Students\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Changing a student's year (decision 92): any of roll number, house, choices and batches; what is
 * left out keeps its value. House, subjects and batches are checked in the action against this
 * school's records.
 */
class UpdateEnrollmentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'roll_no' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:999'],
            'house' => ['sometimes', 'nullable', 'string', 'ulid'],
            'choices' => ['sometimes', 'array'],
            'choices.*' => ['nullable', 'string', 'ulid'],
            'batches' => ['sometimes', 'array'],
            'batches.*' => ['string', 'ulid', 'distinct'],
        ];
    }
}
