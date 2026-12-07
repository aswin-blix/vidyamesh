<?php

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Enums\StaffStatus;
use App\Modules\Staff\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Relieves a member of staff on a date, for a reason (decision 100). The record stays, read-only,
 * and is listed among relieved staff. Audited by the model.
 */
final class RelieveStaff
{
    public function handle(Staff $staff, string $on, string $reason): Staff
    {
        if ($staff->status === StaffStatus::Relieved) {
            throw ValidationException::withMessages(['staff' => __('staff.relieved_unchanged', ['name' => $staff->full_name])]);
        }
        $date = CarbonImmutable::parse($on);
        if ($date->lessThan($staff->joined_on)) {
            throw ValidationException::withMessages(['relieved_on' => __('staff.relieved_before_joining')]);
        }
        $staff->forceFill(['status' => StaffStatus::Relieved, 'relieved_on' => $date->toDateString(), 'relieving_reason' => $reason])->save();

        return $staff;
    }
}
