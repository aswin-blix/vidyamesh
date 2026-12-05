<?php

namespace App\Platform\CustomFields\Http\Requests;

use App\Platform\CustomFields\Enums\FieldType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveFieldRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $choice = [FieldType::Choice->value, FieldType::MultiChoice->value];

        return [
            'key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,39}$/'],
            'label' => ['required', 'string', 'max:100'],
            'label_local' => ['nullable', 'string', 'max:100'],
            'type' => ['required', Rule::enum(FieldType::class)],
            'options' => [Rule::requiredIf(in_array($this->input('type'), $choice, true)), 'nullable', 'array', 'max:50'],
            'options.*.value' => ['nullable', 'string', 'regex:/^[a-z0-9_]{1,40}$/'],
            'options.*.label' => ['required', 'string', 'max:100'],
            'options.*.label_local' => ['nullable', 'string', 'max:100'],
            'is_required' => ['boolean'],
            'show_in_list' => ['boolean'],
            'is_sensitive' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'key.regex' => __('custom_fields.key_format'),
        ];
    }

    /** @return array{key: string, label: string, label_local?: ?string, type: string, options?: ?list<array{value?: ?string, label: string, label_local?: ?string}>, is_required?: bool, show_in_list?: bool, is_sensitive?: bool} */
    public function field(): array
    {
        /** @var array{key: string, label: string, label_local?: ?string, type: string, options?: ?list<array{value?: ?string, label: string, label_local?: ?string}>, is_required?: bool, show_in_list?: bool, is_sensitive?: bool} $data */
        $data = $this->validated();

        return $data;
    }
}
