<?php

namespace App\Modules\Staff\Http\Requests;

use App\Modules\Staff\Enums\Classification;
use App\Modules\Staff\Enums\Gender;
use App\Modules\Staff\Enums\StaffType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A member of staff's details, as the add and change forms send them (decision 100). Department,
 * designation, manager, photo and state are checked in the action against this school's records.
 */
class StaffRequest extends FormRequest
{
    /** Fields trimmed, with an empty string read as none. */
    private const TEXT = ['employee_code', 'full_name', 'name_local', 'mobile', 'email', 'classification', 'department', 'designation', 'reports_to', 'photo', 'date_of_birth', 'confirmed_on', 'police_verified_on', 'aadhaar_last4'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'employee_code' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\/\-_. ]+$/'],
            'full_name' => ['required', 'string', 'max:150'],
            'name_local' => ['nullable', 'string', 'max:150'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before:joined_on', 'after:1940-01-01'],
            'mobile' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email:rfc', 'max:150'],
            'staff_type' => ['required', Rule::enum(StaffType::class)],
            'classification' => ['nullable', Rule::enum(Classification::class)],
            'department' => ['nullable', 'string', 'ulid'],
            'designation' => ['nullable', 'string', 'ulid'],
            'reports_to' => ['nullable', 'string', 'ulid'],
            'joined_on' => ['required', 'date_format:Y-m-d'],
            'confirmed_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:joined_on'],
            'photo' => ['nullable', 'string', 'ulid'],
            // Decision 101: POCSO asks for police verification; Aadhaar keeps only its last four digits.
            'police_verified_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'aadhaar_last4' => ['nullable', 'digits:4'],
            'address' => ['nullable', 'array:line,city,state,pin_code'],
            'address.line' => ['nullable', 'string', 'max:300'],
            'address.city' => ['nullable', 'string', 'max:100'],
            'address.state' => ['nullable', 'string', 'size:2'],
            'address.pin_code' => ['nullable', 'regex:/^[1-9][0-9]{5}$/'],
            'custom_fields' => ['nullable', 'array'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'date_of_birth.before' => __('staff.born_before_joining'),
            'confirmed_on.after_or_equal' => __('staff.confirmed_after_joining'),
            'address.pin_code.regex' => __('staff.pin_code'),
            'aadhaar_last4.digits' => __('staff.aadhaar_last4'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $clean = fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim(preg_replace('/\s+/u', ' ', $v) ?? $v)) : $v;
        $merge = array_map($clean, $this->only(self::TEXT));
        if (is_string($merge['aadhaar_last4'] ?? null)) {
            $merge['aadhaar_last4'] = preg_replace('/[\s\-]/', '', $merge['aadhaar_last4']);
        }
        if (is_array($this->input('address'))) {
            $merge['address'] = array_map($clean, $this->input('address'));
        }
        $this->merge($merge);
    }
}
