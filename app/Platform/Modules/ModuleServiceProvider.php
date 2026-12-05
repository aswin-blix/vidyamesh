<?php

namespace App\Platform\Modules;

use App\Platform\Modules\Contracts\SwitchOffCheck;
use App\Platform\Tenancy\Queue\SchoolFanOut;
use App\Platform\Tenancy\TenantContext;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use ReflectionClass;

/**
 * The provider every business module extends (decision 80). What a module declares through
 * it belongs to the module, taken from the folder the provider sits in.
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    /** Scheduled commands, recorded as their module's like engine definitions. */
    public const SCHEDULED = 'scheduled_command';

    /** What the module declares: its routes and whatever it defines in the platform's engines. */
    abstract protected function declarations(): void;

    /**
     * Not for modules to replace: everything defined inside `declarations()` is recorded as
     * this module's, so the engines leave it out where the module is off.
     */
    final public function boot(): void
    {
        Ownership::declaring($this->module(), fn () => $this->declarations());
    }

    /** The module's key, from the `module.php` beside the provider. */
    final protected function module(): string
    {
        $folder = dirname((string) (new ReflectionClass($this))->getFileName());

        return $this->app->make(ModuleRegistry::class)->ownerOf($folder)
            ?? throw new \LogicException(static::class.' does not sit in a module folder with a module.php.');
    }

    /**
     * Work the module does for every school on a schedule. It becomes the command `$name`,
     * which visits only the schools where the module is on, inside each school's context.
     * This is the only way a module schedules work.
     *
     * @param  Closure(TenantContext): void  $work
     * @param  Closure(ScheduledEvent): mixed  $when  such as fn ($event) => $event->dailyAt('07:00')->timezone('Asia/Kolkata')
     */
    final protected function everySchool(string $name, string $purpose, Closure $work, Closure $when): void
    {
        $module = $this->module();
        Ownership::record(self::SCHEDULED, $name);

        Artisan::command($name, function (SchoolFanOut $schools, Modules $modules) use ($module, $work) {
            /** @var Command $this */
            $visited = 0;
            $schools->eachActiveSchool(function (TenantContext $context) use ($modules, $module, $work, &$visited): void {
                if ($modules->enabled($module)) {
                    $work($context);
                    $visited++;
                }
            });

            $this->info("Schools using the module: {$visited}.");
        })->purpose($purpose);

        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $when($schedule->command($name)));
    }

    /**
     * Listen to an event. The listener is not called where the module is off. A queued
     * listener is queued as usual and dropped when it runs (SkipJobsOfModulesOff).
     * This is the only way a module listens.
     *
     * @param  class-string  $event
     * @param  class-string  $listener
     */
    final protected function listen(string $event, string $listener): void
    {
        if (is_a($listener, ShouldQueue::class, true)) {
            Event::listen($event, $listener);

            return;
        }

        $module = $this->module();
        Event::listen($event, function (object $payload) use ($module, $listener): void {
            if (app(Modules::class)->serves($module)) {
                app($listener)->handle($payload);
            }
        });
    }

    /**
     * Offer other modules a contract, with the answer they get where this module is off
     * (no dues, no figures). A module that requires this one never meets the second.
     *
     * @param  class-string  $contract
     * @param  class-string  $answer
     * @param  class-string  $whenOff
     */
    final protected function contract(string $contract, string $answer, string $whenOff): void
    {
        foreach ([$answer, $whenOff] as $implementation) {
            if (! is_a($implementation, $contract, true)) {
                throw new InvalidArgumentException("{$implementation} does not implement {$contract}.");
            }
        }

        $module = $this->module();
        $this->app->bind($contract, fn ($app) => $app->make($app->make(Modules::class)->serves($module) ? $answer : $whenOff));
    }

    /**
     * What stands in the way of switching the module off: unfinished work that blocks, and
     * warnings. Approvals still waiting are checked for every module without this.
     *
     * @param  class-string<SwitchOffCheck>  $check
     */
    final protected function switchOffCheck(string $check): void
    {
        SwitchOffChecks::define($this->module(), $check);
    }

    /** Load the module's routes file. This is the only way a module adds routes. */
    final protected function routes(string $file): void
    {
        self::loadModuleRoutes($this->module(), $file);
    }

    /** Served under /api/v1 like every other route, and refused while the module is off. */
    final public static function loadModuleRoutes(string $module, string $file): void
    {
        if (app()->routesAreCached()) {
            return;
        }

        Route::middleware(['api', "module:{$module}"])->prefix('api/v1')->group($file);
    }
}
