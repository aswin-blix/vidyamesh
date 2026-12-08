<?php

namespace App\Modules\Fees\Listeners;

use App\Modules\Fees\Plans\FeePlans;
use App\Modules\Students\Events\EnrollmentChanged;
use Throwable;

/**
 * A student's year changed: their fee plans follow at once (decision 113). The change itself is
 * already committed, so a failure here is reported, not passed on; the nightly run catches up.
 */
final class FollowEnrollment
{
    public function __construct(private readonly FeePlans $plans) {}

    public function handle(EnrollmentChanged $event): void
    {
        try {
            $this->plans->syncEnrollment($event->enrollmentId);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
