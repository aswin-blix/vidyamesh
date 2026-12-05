<?php

use App\Platform\Access\Models\Permission;
use App\Platform\Access\Models\Role;
use App\Platform\Access\PermissionRegistry;
use App\Platform\Modules\Models\SchoolFeaturePeriod;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Modules\Modules;
use App\Platform\Modules\ModuleServiceProvider;
use App\Platform\Modules\Ownership;
use App\Platform\Tenancy\Enums\ScopeLevel;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

/*
| The switch-off suite (decision 80; docs/architecture/11, Section 14.7). For every optional
| module in the registry, real ones and the test-only ones: switched off, nothing of it can
| be reached; switched on, everything is back. A new module is covered the day it is added.
*/

beforeEach(function () {
    $this->useProbeModules();
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
});

/**
 * Every route of the module, with made-up IDs: the switch answers before anything else.
 *
 * @return list<array{0: string, 1: string}>
 */
function moduleRoutes(string $module): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route) => in_array("module:{$module}", $route->gatherMiddleware(), true))
        ->flatMap(fn (RoutingRoute $route) => collect($route->methods())->reject(fn (string $method) => $method === 'HEAD')
            ->map(fn (string $method) => [$method, '/'.preg_replace('/\{[^}]+\}/', '01JEXAMPLEXXXXXXXXXXXXXXXX', $route->uri())]))
        ->values()->all();
}

it('closes everything of every optional module when it is off, and opens it all again when it is on', function () {
    $registry = app(ModuleRegistry::class);
    $permissions = app(PermissionRegistry::class);
    expect($registry->optional())->not->toBeEmpty();

    // Everything the school could reach of the module right now.
    $reachable = function (string $module, array $granted): array {
        $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
        $held = $browser->get('/api/v1/me')->json('data.permissions');

        $routes = collect(moduleRoutes($module))->map(function (array $route) use ($browser) {
            $response = match ($route[0]) {
                'GET' => $browser->get($route[1]),
                'DELETE' => $browser->delete($route[1]),
                'PUT' => $browser->put($route[1], []),
                'PATCH' => $browser->patch($route[1], []),
                default => $browser->post($route[1], []),
            };

            return $response->json('code') !== 'module_off';
        });

        $definitions = $this->inSchool($this->chennai, fn () => collect(Ownership::kinds())
            ->flatMap(fn (string $kind) => collect(Ownership::owned($kind))
                ->filter(fn (string $owner) => $owner === $module)
                ->map(fn (string $owner, string $key) => Ownership::usable($kind, $key))
                ->values())
            ->all());

        $schedules = collect(Ownership::owned(ModuleServiceProvider::SCHEDULED))->filter(fn (string $owner) => $owner === $module)->keys()
            ->map(function (string $command) {
                Artisan::call($command);

                return ! str_contains(Artisan::output(), 'Schools using the module: 0.');
            });

        return [
            'permissions' => array_values(array_intersect($granted, $held)),
            'routes' => [$routes->filter()->count(), $routes->count()],
            'definitions' => [count(array_filter($definitions)), count($definitions)],
            'schedules' => [$schedules->filter()->count(), $schedules->count()],
        ];
    };

    $tried = ['permissions' => 0, 'routes' => 0, 'schedules' => 0];

    foreach (array_keys($registry->optional()) as $module) {
        // The School Admin is given every school permission of the module, as a school could.
        $granted = array_values(array_filter(
            array_keys(array_filter($permissions->switched(), fn (string $switch) => $switch === $module)),
            fn (string $name) => $permissions->grantableAt($name, ScopeLevel::School),
        ));
        $this->inSchool($this->chennai, fn () => Role::query()->where('template_key', 'school_admin')->firstOrFail()
            ->permissions()->syncWithoutDetaching(Permission::on('platform')->whereIn('name', $granted)->pluck('id')->all()));

        // What it needs is on; the module itself is off.
        foreach ($registry->requirements($module) as $required) {
            $this->switchModule($this->chennai, $required);
        }

        $off = $reachable($module, $granted);
        expect($off['permissions'])->toBe([], "{$module}: permissions held while off")
            ->and($off['routes'][0])->toBe(0, "{$module}: routes open while off")
            ->and($off['definitions'][0])->toBe(0, "{$module}: engine definitions usable while off")
            ->and($off['schedules'][0])->toBe(0, "{$module}: scheduled work ran while off");

        $this->switchModule($this->chennai, $module);

        $on = $reachable($module, $granted);
        $tried = ['permissions' => $tried['permissions'] + count($granted), 'routes' => $tried['routes'] + $on['routes'][1], 'schedules' => $tried['schedules'] + $on['schedules'][1]];
        expect($on['permissions'])->toBe($granted, "{$module}: permissions missing while on")
            ->and($on['routes'][0])->toBe($on['routes'][1], "{$module}: routes closed while on")
            ->and($on['definitions'][0])->toBe($on['definitions'][1], "{$module}: engine definitions refused while on")
            ->and($on['schedules'][0])->toBe($on['schedules'][1], "{$module}: scheduled work skipped while on");

        // Back to nothing for the next module.
        $this->inSchool($this->chennai, function () {
            foreach (SchoolFeaturePeriod::query()->whereNull('ended_at')->orderByDesc('id')->get() as $period) {
                $period->update(['ended_at' => now(), 'end_reason' => 'Next module in the suite']);
            }
            app(Modules::class)->forget();
        });
    }

    // The suite looked at something: the test-only module has a permission, a route and scheduled work.
    expect($tried['permissions'])->toBeGreaterThan(0)
        ->and($tried['routes'])->toBeGreaterThan(0)
        ->and($tried['schedules'])->toBeGreaterThan(0);
});
