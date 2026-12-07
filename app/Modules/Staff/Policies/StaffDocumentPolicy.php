<?php

namespace App\Modules\Staff\Policies;

use App\Modules\Staff\Models\StaffDocument;
use App\Platform\Access\Policies\Policy;
use App\Platform\Identity\Models\User;

/** Who may open the file of a staff record (decision 101): those who see the whole staff record. */
class StaffDocumentPolicy extends Policy
{
    public function view(User $user, StaffDocument $record): bool
    {
        return $this->holds($user, 'staff.profile.view');
    }
}
