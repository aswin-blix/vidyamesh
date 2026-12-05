<?php

namespace App\Platform\Console;

use App\Platform\Audit\AuditSubjects;
use App\Platform\Console\Domains\DnsLookup;
use App\Platform\Console\Domains\SystemDnsLookup;
use App\Platform\Console\Implementation\Models\ImplementationItem;
use App\Platform\Console\SignUps\Models\SignUp;
use App\Platform\Identity\Models\Impersonation;
use App\Platform\Plans\Models\FeatureOverride;
use App\Platform\Plans\Models\Plan;
use App\Platform\Plans\Models\Subscription;
use App\Platform\Tenancy\Models\Domain;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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
        AuditSubjects::register('plan', Plan::class);
        AuditSubjects::register('subscription', Subscription::class);
        AuditSubjects::register('feature_override', FeatureOverride::class);
        AuditSubjects::register('signup', SignUp::class);
        AuditSubjects::register('implementation_item', ImplementationItem::class);
        AuditSubjects::register('impersonation', Impersonation::class);

        // The public sign-up (decision 74): five new ones an hour from one address, and a
        // steady pace for the steps behind the private link.
        RateLimiter::for('signups', fn (Request $request) => Limit::perHour(5)->by((string) $request->ip()));
        RateLimiter::for('signup-steps', fn (Request $request) => Limit::perMinute(60)->by((string) $request->ip()));
        // Support sessions: enough for real work, not for sweeping through schools (decision 76).
        RateLimiter::for('impersonations', fn (Request $request) => Limit::perHour(20)->by((string) $request->user()?->getAuthIdentifier()));
    }
}
