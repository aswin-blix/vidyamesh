<?php

namespace App\Platform\Messaging\Http\Requests;

use App\Platform\Messaging\Actions\SavePreferences;
use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Enums\MessageCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePreferencesRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $time = 'date_format:H:i';

        return [
            'quiet_hours' => ['required', 'array:from,to'],
            'quiet_hours.from' => ['required', $time],
            'quiet_hours.to' => ['required', $time],
            'choices' => ['present', 'array', 'max:40'],
            'choices.*' => ['array:category,channel,enabled'],
            'choices.*.category' => ['required', Rule::in(array_map(fn (MessageCategory $c) => $c->value, SavePreferences::categories()))],
            'choices.*.channel' => ['required', Rule::in(array_map(fn (Channel $c) => $c->value, SavePreferences::channels()))],
            'choices.*.enabled' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['choices.*.category.in' => __('messaging.preferences_locked')];
    }
}
