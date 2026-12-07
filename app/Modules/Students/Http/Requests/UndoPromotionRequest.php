<?php

namespace App\Modules\Students\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Why a promotion is taken back (decision 108). */
class UndoPromotionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:300']];
    }
}
