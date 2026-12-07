<?php

namespace App\Modules\Students\Http\Requests;

use App\Modules\Students\Enums\BloodGroup;
use App\Modules\Students\Enums\CwsnType;
use App\Modules\Students\Enums\Gender;
use App\Modules\Students\Enums\Religion;
use App\Modules\Students\Enums\SocialCategory;
use App\Modules\Students\Support\AadhaarNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A student's profile, as the admission form and the edit form send it (decision 90). The section,
 * the photo and the state are checked in the action, against this school's records.
 */
class StudentRequest extends FormRequest
{
    /** Fields trimmed, with an empty string read as none. */
    private const TEXT = [
        'admission_no', 'full_name', 'name_local', 'community', 'mother_tongue', 'nationality', 'aadhaar_last4', 'aadhaar',
        'apaar_id', 'pen', 'state_student_id', 'blood_group', 'category', 'religion', 'cwsn_type', 'photo',
    ];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'admission_no' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9\/\-_. ]+$/'],
            'admission_date' => ['required', 'date_format:Y-m-d'],
            'full_name' => ['required', 'string', 'max:150'],
            'name_local' => ['nullable', 'string', 'max:150'],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before:admission_date', 'after:1990-01-01'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'blood_group' => ['nullable', Rule::enum(BloodGroup::class)],
            'category' => ['nullable', Rule::enum(SocialCategory::class)],
            'religion' => ['nullable', Rule::enum(Religion::class)],
            'community' => ['nullable', 'string', 'max:60'],
            'mother_tongue' => ['nullable', 'string', 'max:40'],
            'nationality' => ['nullable', 'string', 'max:40'],
            'aadhaar_last4' => ['nullable', 'digits:4'],
            // The full number (decision 96): only where the school keeps it, checked in the action.
            'aadhaar' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail) {
                if (! is_string($value) || ! AadhaarNumber::valid($value)) {
                    $fail(__('students.aadhaar.invalid'));
                }
            }],
            'apaar_id' => ['nullable', 'digits:12'],
            'pen' => ['nullable', 'digits:11'],
            'state_student_id' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-\/]+$/'],
            'is_rte' => ['boolean'],
            'cwsn_type' => ['nullable', Rule::enum(CwsnType::class)],
            'is_minority' => ['boolean'],
            'is_bpl' => ['boolean'],
            'is_single_girl_child' => ['boolean'],
            'photo' => ['nullable', 'string', 'ulid'],
            'address' => ['nullable', 'array:line,city,state,pin_code'],
            'address.line' => ['nullable', 'string', 'max:300'],
            'address.city' => ['nullable', 'string', 'max:100'],
            'address.state' => ['nullable', 'string', 'size:2'],
            'address.pin_code' => ['nullable', 'regex:/^[1-9][0-9]{5}$/'],
            'previous_school' => ['nullable', 'array:name,board,last_class,tc_no,left_on'],
            'previous_school.name' => ['nullable', 'string', 'max:150'],
            'previous_school.board' => ['nullable', 'string', 'max:60'],
            'previous_school.last_class' => ['nullable', 'string', 'max:40'],
            'previous_school.tc_no' => ['nullable', 'string', 'max:40'],
            'previous_school.left_on' => ['nullable', 'date_format:Y-m-d'],
            'custom_fields' => ['nullable', 'array'],
            // Why the name, date of birth or category is corrected (decision 98); asked only then.
            'correction_reason' => ['nullable', 'string', 'max:300'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'aadhaar_last4.digits' => __('students.digits.aadhaar_last4'),
            'apaar_id.digits' => __('students.digits.apaar_id'),
            'pen.digits' => __('students.digits.pen'),
            'address.pin_code.regex' => __('students.digits.pin_code'),
            'date_of_birth.before' => __('students.born_before_admission'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $clean = fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim(preg_replace('/\s+/u', ' ', $v) ?? $v)) : $v;
        $merge = array_map($clean, $this->only(self::TEXT));
        foreach (['address', 'previous_school'] as $group) {
            if (is_array($this->input($group))) {
                $merge[$group] = array_map($clean, $this->input($group));
            }
        }
        // Aadhaar, APAAR and PEN are often written with spaces or dashes.
        foreach (['aadhaar_last4', 'aadhaar', 'apaar_id', 'pen'] as $number) {
            if (is_string($merge[$number] ?? null)) {
                $merge[$number] = preg_replace('/[\s\-]/', '', $merge[$number]);
            }
        }
        $this->merge($merge);
    }
}
