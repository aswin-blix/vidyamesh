<?php

namespace App\Modules\Students\Http\Requests;

use App\Modules\Students\Enums\RollRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Numbering a section's roll by a rule (decision 92). */
class NumberRollRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['rule' => ['required', Rule::enum(RollRule::class)]];
    }
}
