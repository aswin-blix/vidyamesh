<?php

namespace App\Modules\SchoolSetup\Http\Requests;

use App\Modules\SchoolSetup\Structure\UsualItems;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Adding the usual items of a list that the school ticked (decision 91). */
class AddUsualItemsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'keys' => ['required', 'array', 'min:1'],
            'keys.*' => ['string', Rule::in(array_column(UsualItems::for((string) $this->route('list')), 'key'))],
        ];
    }
}
