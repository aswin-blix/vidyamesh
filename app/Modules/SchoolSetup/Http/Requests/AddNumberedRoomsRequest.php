<?php

namespace App\Modules\SchoolSetup\Http\Requests;

use App\Modules\SchoolSetup\Actions\AddNumberedRooms;
use App\Modules\SchoolSetup\Enums\RoomKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Adding a numbered run of rooms (decision 91): the name with # for the number, the first and last numbers, the kind and size. */
class AddNumberedRoomsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'pattern' => ['required', 'string', 'max:40', 'regex:/^[^#]*#[^#]*$/'],
            'from' => ['required', 'integer', 'min:0', 'max:99999'],
            'to' => ['required', 'integer', 'min:0', 'max:99999'],
            'kind' => ['required', Rule::enum(RoomKind::class)],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:2000'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isEmpty() && abs((int) $this->input('to') - (int) $this->input('from')) + 1 > AddNumberedRooms::MAX) {
                $validator->errors()->add('to', __('school_setup.structure.too_many_rooms', ['max' => AddNumberedRooms::MAX]));
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['pattern.regex' => __('school_setup.structure.room_pattern')];
    }
}
