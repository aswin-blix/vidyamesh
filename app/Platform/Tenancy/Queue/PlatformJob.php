<?php

namespace App\Platform\Tenancy\Queue;

/**
 * Marks a job that belongs to no tenant: scheduled fan-out, platform billing,
 * housekeeping. It runs in platform scope and can reach tenant data only by
 * dispatching one tenant job per school.
 */
interface PlatformJob {}
