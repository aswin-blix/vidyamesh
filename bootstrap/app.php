<?php

use App\Platform\Identity\Http\Middleware\EnsureMembership;
use App\Platform\Identity\Http\Middleware\NotWhileImpersonating;
use App\Platform\Modules\Exceptions\ModuleOff;
use App\Platform\Modules\Http\Middleware\EnsureModule;
use App\Platform\System\Http\Middleware\AssignRequestId;
use App\Platform\Tenancy\Http\Middleware\ResolveTenant;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Session cookies and CSRF protection for the web app; tokens for the mobile app.
        $middleware->statefulApi();

        // First of all, so that every log line of the request carries its ID.
        $middleware->prepend(AssignRequestId::class);

        $middleware->alias([
            'member' => EnsureMembership::class,
            'not-impersonating' => NotWhileImpersonating::class,
        ]);

        // The tenant must be known before authentication and route model binding,
        // so that a bound record is looked up inside the right school.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: ResolveTenant::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureMembership::class);
        // A module's routes are refused while it is off; the school is known only after `member` (decision 80).
        // Before bindings and `can:`, so a switched-off module answers `module_off`, not a missing permission.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureModule::class);

        // The web app answers unauthenticated requests with JSON, never a redirect.
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        Integration::handles($exceptions);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Something of a module that is off here was asked for (decision 80).
        $exceptions->render(fn (ModuleOff $e) => response()->json(['message' => __('modules.off'), 'code' => 'module_off', 'module' => $e->module], 403));
    })->create();
