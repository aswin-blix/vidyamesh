<?php

namespace App\Modules\SchoolSetup\Http\Requests;

use App\Modules\SchoolSetup\Enums\CalendarEntryKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Adding or changing a calendar entry (decision 89). Dates and classes are checked in SaveCalendar. */
class SaveCalendarEntryRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(CalendarEntryKind::class)],
            'title' => ['required', 'string', 'max:120'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d'],
            // Empty: the whole school.
            'classes' => ['nullable', 'array', 'max:30'],
            'classes.*' => ['string', 'ulid'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $this->only(['kind', 'title', 'starts_on', 'ends_on'])));
    }
}
