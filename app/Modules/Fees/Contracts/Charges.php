<?php

namespace App\Modules\Fees\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * The charge posting API (decision 117; document 11): how a module charges a student. The only
 * way anything but Fees raises a due (rule 8). Call it inside the transaction that records the
 * module's own record, so both stand or fall together.
 */
interface Charges
{
    /**
     * Raises the charge as a due of the student's year, once for its source; again with the same
     * head and amount it changes nothing, with another it replaces the due while nothing is paid
     * or taken off. Answers the due's public ID.
     */
    public function charge(Charge $charge): string;

    /** Cancels the due raised for the source, while nothing is paid on it. */
    public function cancel(Model $source, string $reason): void;
}
