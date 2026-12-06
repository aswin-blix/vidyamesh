<?php

namespace App\Modules\Guardians\Policies;

use App\Modules\Guardians\Models\PickupPerson;
use App\Platform\Access\Policies\Policy;
use App\Platform\Identity\Models\User;

/** Who may open a pickup person's photo (decision 95): those who see guardians. */
class PickupPersonPolicy extends Policy
{
    public function view(User $user, PickupPerson $person): bool
    {
        return $this->holds($user, 'guardians.profile.view');
    }
}
