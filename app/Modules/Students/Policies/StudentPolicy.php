<?php

namespace App\Modules\Students\Policies;

use App\Modules\Students\Models\Student;
use App\Platform\Access\Policies\Policy;
use App\Platform\Identity\Models\User;

/**
 * Which students a person may see and change (decision 90). Every role that holds the permissions
 * today sees the whole school (document 08, "all"); the class group, section and subject scopes
 * join with staff allocation (Phase 2 M3). Also decides who may open a student's photo.
 */
class StudentPolicy extends Policy
{
    /** The list and a student's page: the whole profile, or the basic view (decision 97). */
    public function viewAny(User $user): bool
    {
        return $this->holds($user, 'students.profile.view') || $this->holds($user, 'students.basic.view');
    }

    /** Also who may open the student's photo, which the basic view shows. */
    public function view(User $user, Student $student): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Student $student): bool
    {
        return $this->holds($user, 'students.profile.edit');
    }
}
