<?php

namespace App\Modules\Students\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A student's year was made or changed in a way other modules may follow (decision 113): the
 * enrollment was added, moved to another class, section or stream, left, re-opened or cancelled,
 * or the student's RTE admission changed. Raised by the models themselves, after the change is
 * committed, so no way of changing them can leave it out. It carries only the ID: a listener reads
 * the enrollment, and finds it gone from the lists when it was cancelled.
 */
final readonly class EnrollmentChanged implements ShouldDispatchAfterCommit
{
    public function __construct(public int $enrollmentId) {}
}
