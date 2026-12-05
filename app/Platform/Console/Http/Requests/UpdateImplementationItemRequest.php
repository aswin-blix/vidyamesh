<?php

namespace App\Platform\Console\Http\Requests;

use App\Platform\Console\Implementation\Enums\ItemStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One item of a school's implementation tracker (decision 75). */
class UpdateImplementationItemRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(ItemStatus::class)],
            'owner' => ['nullable', 'string', 'size:26'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'done_on' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
