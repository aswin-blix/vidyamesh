<?php

namespace App\Modules\Students\Policies;

use App\Modules\Students\Models\StudentDocument;
use App\Platform\Access\Policies\Policy;
use App\Platform\Identity\Models\User;

/** Who may open a student's document file (decision 95): those who see the student's profile. */
class StudentDocumentPolicy extends Policy
{
    public function view(User $user, StudentDocument $document): bool
    {
        return $this->holds($user, 'students.profile.view');
    }
}
