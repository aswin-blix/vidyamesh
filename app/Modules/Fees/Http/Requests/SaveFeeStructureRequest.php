<?php

namespace App\Modules\Fees\Http\Requests;

use App\Modules\Fees\Structures\Applicability;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A fee structure's name and the students it applies to; its year when it is added (decision 112). */
class SaveFeeStructureRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'academic_year' => [$this->isMethod('post') ? 'required' : 'prohibited', 'string', 'size:26'],
            'name' => ['required', 'string', 'max:80'],
            'applies_to' => ['required', 'array'],
            'applies_to.classes' => ['required', 'array', 'min:1', 'max:30'],
            'applies_to.classes.*' => ['string', 'size:26'],
            'applies_to.streams' => ['present', 'array', 'max:20'],
            'applies_to.streams.*' => ['string', 'size:26'],
            'applies_to.mediums' => ['present', 'array', 'max:12'],
            'applies_to.mediums.*' => ['string', 'max:5'],
            'applies_to.admission' => ['required', Rule::in(Applicability::ADMISSION)],
            'applies_to.rte' => ['required', Rule::in(Applicability::RTE)],
        ];
    }
}
