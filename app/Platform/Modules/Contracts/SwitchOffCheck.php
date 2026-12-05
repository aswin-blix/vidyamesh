<?php

namespace App\Platform\Modules\Contracts;

use App\Platform\Modules\SwitchOffFinding;

/**
 * What a module says stands in the way of switching it off (decision 80). Declared in the
 * module's provider with `$this->switchOffCheck(Class::class)`; runs in the school's context.
 *
 * Blocks are work someone started that would be left hanging halfway, where money or a
 * waiting person is involved: a payment not settled, a run half done. Warnings are what will
 * stop: reminders, recurring charges, what parents will no longer see.
 */
interface SwitchOffCheck
{
    /** @return list<SwitchOffFinding> */
    public function blocks(): array;

    /** @return list<SwitchOffFinding> */
    public function warnings(): array;
}
