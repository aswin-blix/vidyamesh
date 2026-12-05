<?php

namespace App\Platform\Console\Http\Requests;

use App\Platform\Tenancy\Enums\OrganizationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Suspending or reopening an organization affects every school in it, so it says why. Leaving
 * and deleted wait for the data export and deletion process.
 */
class ChangeStatusRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(OrganizationStatus::class)->except([OrganizationStatus::Leaving, OrganizationStatus::Deleted])],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
