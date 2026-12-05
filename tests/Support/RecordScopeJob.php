<?php

namespace Tests\Support;

use App\Platform\Tenancy\Queue\PlatformJob;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** A platform job that records the scope it ran in. */
class RecordScopeJob implements PlatformJob, ShouldQueue
{
    use Queueable;

    public static ?string $seen = null;

    public function handle(Tenancy $tenancy): void
    {
        self::$seen = $tenancy->current()?->scope->value;
    }
}
