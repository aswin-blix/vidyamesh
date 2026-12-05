<?php

namespace App\Modules\SchoolSetup\Policies;

use App\Platform\Access\Policies\Policy;
use App\Platform\Identity\Models\User;
use App\Platform\Tenancy\Models\School;

/**
 * A school's own record. Row-level security already hides every other school, so anyone signed in
 * here sees it, and with it its branding pictures; changing it needs `school.profile.edit`.
 */
class SchoolPolicy extends Policy
{
    public function view(User $user, School $school): bool
    {
        return true;
    }

    public function update(User $user, School $school): bool
    {
        return $this->holds($user, 'school.profile.edit');
    }
}
