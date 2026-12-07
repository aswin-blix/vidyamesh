<?php

namespace App\Modules\Staff\Policies;

use App\Modules\Staff\Models\Staff;
use App\Platform\Access\Policies\Policy;
use App\Platform\Identity\Models\User;

/**
 * Who may see staff (decision 100): the whole record, or the directory. Also decides who may open
 * a member of staff's photo, which the directory shows.
 */
class StaffPolicy extends Policy
{
    public function viewAny(User $user): bool
    {
        return $this->holds($user, 'staff.profile.view') || $this->holds($user, 'staff.directory.view');
    }

    public function view(User $user, Staff $staff): bool
    {
        return $this->viewAny($user);
    }
}
