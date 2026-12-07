<?php

namespace App\Modules\Students\Http\Requests;

use App\Modules\Students\Models\PromotionDecision;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What to do with each of a section's students at the year's end (decision 108). */
class PromoteRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'decisions' => ['required', 'array', 'min:1', 'max:200'],
            'decisions.*.enrollment' => ['required', 'string', 'ulid'],
            'decisions.*.decision' => ['required', Rule::in(PromotionDecision::DECISIONS)],
            'decisions.*.section' => ['nullable', 'string', 'ulid'],
        ];
    }
}
