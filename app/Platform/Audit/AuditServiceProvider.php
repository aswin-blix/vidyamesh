<?php

namespace App\Platform\Audit;

use Illuminate\Support\ServiceProvider;

class AuditServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One per request or job, so a reason set with because() never leaks into the next.
        $this->app->scoped(AuditLogger::class);
    }
}
