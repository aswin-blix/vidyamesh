<?php

namespace App\Platform\Modules;

use App\Platform\Modules\Http\Middleware\EnsureModule;
use App\Platform\Modules\Queue\SkipJobsOfModulesOff;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Module switches (decision 80): which modules exist, and which are on for a school. */
class ModulesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The manifests are read from files once per process.
        $this->app->singleton(ModuleRegistry::class);
        $this->app->scoped(Modules::class);
    }

    public function boot(Router $router): void
    {
        // Sorted after `member` in bootstrap/app.php: the school is known only then.
        $router->aliasMiddleware('module', EnsureModule::class);

        // A job of a module that is off in its school does not run. This is the bus's only pipe.
        $this->app->make(Dispatcher::class)->pipeThrough([SkipJobsOfModulesOff::class]);

        // What was worked out holds for one request.
        Event::listen(RequestHandled::class, function (): void {
            if ($this->app->resolved(Modules::class)) {
                $this->app->make(Modules::class)->forget();
            }
        });
    }
}
