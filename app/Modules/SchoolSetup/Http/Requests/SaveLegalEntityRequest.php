<?php

namespace App\Modules\SchoolSetup\Http\Requests;

use App\Modules\SchoolSetup\Enums\AccountingBasis;
use App\Modules\SchoolSetup\Enums\LegalEntityKind;
use App\Platform\Tenancy\Models\State;
use App\Support\IndianIds;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Adding or changing a legal entity (decision 79). The PAN is never sent back to the screen,
 * so on a change a missing PAN keeps the one saved.
 */
class SaveLegalEntityRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'kind' => ['required', Rule::enum(LegalEntityKind::class)],
            'pan' => ['nullable', 'string', $this->check(fn (string $v) => IndianIds::isPan($v), 'school_setup.pan_invalid')],
            'tan' => ['nullable', 'string', $this->check(fn (string $v) => IndianIds::isTan($v), 'school_setup.tan_invalid')],
            'gstin' => ['nullable', 'string', $this->check(fn (string $v) => IndianIds::isGstin($v), 'school_setup.gstin_invalid'), $this->gstinMatches()],
            'registration_no' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:500'],
            'accounting_basis' => ['nullable', Rule::enum(AccountingBasis::class)],
            'books_start_on' => ['nullable', 'date_format:Y-m-d'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(collect($this->only(['name', 'registration_no', 'address']))
            ->map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v)->all());
        $this->merge(collect($this->only(['pan', 'tan', 'gstin']))
            ->map(fn ($v) => is_string($v) ? IndianIds::clean($v) : $v)->all());
    }

    private function check(Closure $valid, string $message): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($valid, $message): void {
            if (! is_string($value) || ! $valid($value)) {
                $fail(__($message));
            }
        };
    }

    /** The GSTIN starts with a real state code and carries the entity's PAN. */
    private function gstinMatches(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! IndianIds::isGstin($value)) {
                return;
            }
            if (! State::query()->where('gst_code', IndianIds::gstinStateCode($value))->exists()) {
                $fail(__('school_setup.gstin_state_unknown'));
            }
            $pan = $this->input('pan');
            if (is_string($pan) && $pan !== '' && IndianIds::gstinPan($value) !== $pan) {
                $fail(__('school_setup.gstin_pan_mismatch'));
            }
        };
    }
}
