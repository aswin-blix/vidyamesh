<?php

namespace App\Platform\Console;

use App\Platform\Audit\AuditSubjects;
use App\Platform\Console\Domains\DnsLookup;
use App\Platform\Console\Domains\SystemDnsLookup;
use App\Platform\Tenancy\Models\Domain;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use Illuminate\Support\ServiceProvider;

/** The Super Admin console (decision 72). */
class ConsoleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(DnsLookup::class, SystemDnsLookup::class);
    }

    public function boot(): void
    {
        AuditSubjects::register('organization', Organization::class);
        AuditSubjects::register('school', School::class);
        AuditSubjects::register('domain', Domain::class);
    }
}
