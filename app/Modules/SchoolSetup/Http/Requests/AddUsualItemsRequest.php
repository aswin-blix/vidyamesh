<?php

namespace App\Modules\SchoolSetup\Http\Requests;

use App\Modules\SchoolSetup\Structure\UsualItems;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Adding the usual items of a list that the school ticked (decision 91), from one of its sets. */
class AddUsualItemsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $list = (string) $this->route('list');

        return [
            'set' => ['required', 'string', Rule::in(array_keys(UsualItems::sets($list)))],
            'keys' => ['required', 'array', 'min:1'],
            'keys.*' => ['string', Rule::in(array_column(UsualItems::for($list, (string) $this->input('set')), 'key'))],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['set' => $this->input('set', 'general')]);
    }
}
