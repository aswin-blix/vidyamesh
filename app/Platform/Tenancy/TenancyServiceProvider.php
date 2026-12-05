<?php

namespace App\Platform\Tenancy;

use App\Platform\Tenancy\Http\Middleware\ResolveTenant;
use App\Platform\Tenancy\Queue\TenantQueueBridge;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class TenancyServiceProvider extends ServiceProvider
{
    /** Commands that change the schema. They run as the owner role. */
    private const SCHEMA_COMMANDS = ['migrate', 'migrate:fresh', 'migrate:install', 'migrate:refresh', 'migrate:reset', 'migrate:rollback', 'migrate:status', 'db:wipe'];

    public function register(): void
    {
        // Scoped: a new instance for every request and every queued job, so a
        // context can never survive from one to the next.
        $this->app->scoped(Tenancy::class);
        $this->app->singleton(TenantQueueBridge::class);
        $this->app->singleton(DomainResolver::class, fn ($app) => new DomainResolver($app['cache.store']));
    }

    public function boot(Router $router): void
    {
        $router->aliasMiddleware('tenant', ResolveTenant::class);

        $this->carryContextWithJobs();
        $this->runSchemaCommandsAsOwner();
    }

    private function carryContextWithJobs(): void
    {
        Queue::createPayloadUsing(fn (): array => $this->app->make(TenantQueueBridge::class)->payload());

        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            $this->app->make(TenantQueueBridge::class)->starting($event->job);
        });

        // JobProcessed fires on success and JobExceptionOccurred on failure: exactly one of them per attempt.
        Event::listen([JobProcessed::class, JobExceptionOccurred::class], function (): void {
            $this->app->make(TenantQueueBridge::class)->finished();
        });
    }

    /**
     * The application role cannot change the schema, so migrations switch to
     * the owner connection for as long as the command runs.
     */
    private function runSchemaCommandsAsOwner(): void
    {
        // Schema commands call each other (migrate:fresh runs db:wipe, then migrate),
        // so the switch back happens only when the command that started it finishes.
        $outermost = null;

        Event::listen(CommandStarting::class, function (CommandStarting $event) use (&$outermost): void {
            if ($outermost === null && in_array($event->command, self::SCHEMA_COMMANDS, true)) {
                $outermost = $event->command;
                config(['database.default' => 'owner']);
            }
        });

        Event::listen(CommandFinished::class, function (CommandFinished $event) use (&$outermost): void {
            if ($outermost !== null && $event->command === $outermost) {
                $outermost = null;
                config(['database.default' => Tenancy::TENANT_CONNECTION]);
            }
        });
    }
}
