<?php

namespace App\Modules\Fees\Demands;

use App\Modules\Fees\Contracts\Charge;
use App\Modules\Fees\Contracts\Charges;
use App\Platform\Modules\Exceptions\ModuleOff;
use Illuminate\Database\Eloquent\Model;

/** Where Fees is off there is no student ledger to charge: a module that only works with Fees asks first. */
final class ChargesOff implements Charges
{
    public function charge(Charge $charge): string
    {
        throw new ModuleOff('fees', 'Charging a student');
    }

    public function cancel(Model $source, string $reason): void
    {
        throw new ModuleOff('fees', 'Cancelling a charge');
    }
}
