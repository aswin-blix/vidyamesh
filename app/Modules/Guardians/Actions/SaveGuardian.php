<?php

namespace App\Modules\Guardians\Actions;

use App\Modules\Guardians\Models\Guardian;
use App\Modules\Guardians\Support\MobileNumber;
use App\Platform\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * A guardian's details (decision 94). Mobile numbers are kept as +91 and ten digits. Changing the
 * mobile needs a reason, which the audit log keeps with the change.
 */
final class SaveGuardian
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  array<string, mixed>  $data  as GuardianRequest validates it */
    public function create(array $data): Guardian
    {
        return Guardian::query()->create($this->fields($data));
    }

    /** @param  array<string, mixed>  $data  as GuardianRequest validates it, with `mobile_reason` */
    public function update(Guardian $guardian, array $data): Guardian
    {
        $fields = $this->fields($data);
        $guardian->fill($fields);
        if (! $guardian->isDirty('mobile')) {
            $guardian->save();

            return $guardian;
        }
        $reason = trim((string) ($data['mobile_reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['mobile_reason' => __('guardians.mobile_reason_needed')]);
        }

        return $this->audit->because($reason, function () use ($guardian) {
            $guardian->save();

            return $guardian;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $data): array
    {
        $address = array_filter((array) ($data['address'] ?? []), fn ($v) => $v !== null && $v !== '');

        return [
            'full_name' => $data['full_name'],
            'name_local' => $data['name_local'] ?? null,
            'mobile' => MobileNumber::normalize($data['mobile'] ?? null),
            'alt_mobile' => MobileNumber::normalize($data['alt_mobile'] ?? null),
            'email' => isset($data['email']) ? mb_strtolower((string) $data['email']) : null,
            'occupation' => $data['occupation'] ?? null,
            'education' => $data['education'] ?? null,
            'income_band' => $data['income_band'] ?? null,
            'language' => $data['language'] ?? 'en',
            'address' => $address === [] ? null : $address,
        ];
    }
}
