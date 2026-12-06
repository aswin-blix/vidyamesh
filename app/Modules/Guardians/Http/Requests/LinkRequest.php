<?php

namespace App\Modules\Guardians\Http\Requests;

use App\Modules\Guardians\Enums\Relation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** How a guardian is linked to a student (decision 94). */
class LinkRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'relation' => ['required', Rule::enum(Relation::class)],
            'is_primary_contact' => ['boolean'],
            'is_fee_payer' => ['boolean'],
            'lives_with' => ['boolean'],
            'can_pickup' => ['boolean'],
            'custody_restricted' => ['boolean'],
            'restriction_note' => ['nullable', 'string', 'max:300', 'required_if_accepted:custody_restricted'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['restriction_note.required_if_accepted' => __('guardians.restriction_note_needed')];
    }
}
