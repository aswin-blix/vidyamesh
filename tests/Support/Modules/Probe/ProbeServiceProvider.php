<?php

namespace Tests\Support\Modules\Probe;

use App\Platform\Modules\ModuleServiceProvider;
use App\Platform\Tenancy\TenantContext;

/** The test module's provider: declares through the helpers, as a real module does. */
class ProbeServiceProvider extends ModuleServiceProvider
{
    /** @var list<int> schools the scheduled work ran for */
    public static array $visited = [];

    protected function declarations(): void
    {
        $this->routes(__DIR__.'/routes.php');
        $this->everySchool('probe:remind', 'Remind each school using the test module', function (TenantContext $context): void {
            self::$visited[] = (int) $context->schoolId;
        }, fn ($event) => $event->dailyAt('07:00')->timezone('Asia/Kolkata'));
        $this->listen(ProbeEvent::class, ProbeListener::class);
        $this->listen(ProbeEvent::class, ProbeQueuedListener::class);
        $this->contract(ProbeDues::class, ProbeDuesAnswer::class, ProbeNoDues::class);
        $this->switchOffCheck(ProbeSwitchOffCheck::class);
    }
}
