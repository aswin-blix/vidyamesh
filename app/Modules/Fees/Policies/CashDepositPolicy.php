<?php

namespace App\Modules\Fees\Policies;

use App\Modules\Fees\Models\CashDeposit;
use App\Platform\Access\Policies\Policy;
use App\Platform\Identity\Models\User;

/** Who may open a cash deposit's bank slip (decision 123): those who see day-end closing, and the person who recorded it. */
class CashDepositPolicy extends Policy
{
    public function view(User $user, CashDeposit $deposit): bool
    {
        return $this->holds($user, 'fees.closing.view') || $deposit->deposited_by === $user->id;
    }
}
