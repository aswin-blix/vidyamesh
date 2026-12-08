<?php

use App\Platform\Modules\ModuleRegistry;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/*
| The rules that keep a module inside its switch (decision 80). They read the real
| app/Modules folder, so a new module is checked the day it is added.
*/

/** A folder with a module.php, for trying out manifests. */
function manifestFolder(string $name, array $manifest): string
{
    $folder = sys_get_temp_dir().'/vidyamesh-modules-'.Str::random(8).'/'.$name;
    mkdir($folder, 0777, true);
    file_put_contents("{$folder}/module.php", '<?php return '.var_export($manifest, true).';');

    return $folder;
}

it('finds a manifest in every module folder', function () {
    $registry = app(ModuleRegistry::class);

    expect(array_keys($registry->all()))->toHaveCount(count(glob(app_path('Modules').'/*', GLOB_ONLYDIR)))
        ->and($registry->get('school_setup')->isCore())->toBeTrue()
        ->and($registry->ownerOf(app_path('Modules/SchoolSetup/Http/Controllers')))->toBe('school_setup')
        ->and($registry->ownerOf(app_path('Platform/Audit')))->toBeNull();
});

it('puts every route of a module behind that module\'s switch', function () {
    $registry = app(ModuleRegistry::class);
    $checked = 0;

    foreach (Route::getRoutes() as $route) {
        /** @var RoutingRoute $route */
        $controller = $route->getAction('controller');

        if (! is_string($controller) || ! str_starts_with($controller, 'App\\Modules\\')) {
            continue;
        }

        $folder = app_path('Modules/'.explode('\\', $controller)[2]);
        $module = $registry->ownerOf($folder);

        // A route without it was not loaded through its module's provider.
        expect($module)->not->toBeNull("{$controller} is not in a module folder with a module.php")
            ->and(in_array("module:{$module}", $route->gatherMiddleware(), true))->toBeTrue("{$route->uri()} is not behind module:{$module}");
        $checked++;
    }

    expect($checked)->toBeGreaterThan(0);
});

it('keeps module routes out of the shared routes file', function () {
    expect(file_get_contents(base_path('routes/api.php')))->not->toContain('App\\Modules\\');
});

it('refuses a folder with no manifest, a bad key, or two modules with one key', function () {
    $empty = sys_get_temp_dir().'/vidyamesh-modules-'.Str::random(8);
    mkdir($empty);
    expect(fn () => (new ModuleRegistry([$empty]))->all())->toThrow(InvalidArgumentException::class, 'has no module.php');

    expect(fn () => (new ModuleRegistry([manifestFolder('A', ['key' => 'Bad-Key', 'kind' => 'optional'])]))->all())
        ->toThrow(InvalidArgumentException::class, 'lowercase letters');

    expect(fn () => (new ModuleRegistry([
        manifestFolder('A', ['key' => 'fees', 'kind' => 'optional']),
        manifestFolder('B', ['key' => 'fees', 'kind' => 'optional']),
    ]))->all())->toThrow(InvalidArgumentException::class, 'declared twice');
});

it('refuses requirements that cannot hold', function () {
    expect(fn () => (new ModuleRegistry([manifestFolder('A', ['key' => 'hostel', 'kind' => 'optional', 'requires' => ['fees']])]))->all())
        ->toThrow(InvalidArgumentException::class, 'not another module');

    expect(fn () => (new ModuleRegistry([
        manifestFolder('A', ['key' => 'students', 'kind' => 'core', 'requires' => ['fees']]),
        manifestFolder('B', ['key' => 'fees', 'kind' => 'optional']),
    ]))->all())->toThrow(InvalidArgumentException::class, 'cannot require the optional module');

    expect(fn () => (new ModuleRegistry([
        manifestFolder('A', ['key' => 'fees', 'kind' => 'optional', 'requires' => ['students']]),
        manifestFolder('B', ['key' => 'students', 'kind' => 'core']),
    ]))->all())->toThrow(InvalidArgumentException::class, 'Leave it out');

    expect(fn () => (new ModuleRegistry([
        manifestFolder('A', ['key' => 'fees', 'kind' => 'optional', 'requires' => ['hostel']]),
        manifestFolder('B', ['key' => 'hostel', 'kind' => 'optional', 'requires' => ['fees']]),
    ]))->all())->toThrow(InvalidArgumentException::class, 'in a circle');
});

it('knows what a module needs and what needs it, through other modules too', function () {
    $registry = new ModuleRegistry([
        manifestFolder('A', ['key' => 'fees', 'kind' => 'optional']),
        manifestFolder('B', ['key' => 'hostel', 'kind' => 'optional', 'requires' => ['fees']]),
        manifestFolder('C', ['key' => 'mess', 'kind' => 'optional', 'requires' => ['hostel'], 'works_with' => ['fees']]),
    ]);

    expect($registry->requirements('mess'))->toBe(['fees', 'hostel'])
        ->and($registry->dependents('fees'))->toBe(['hostel', 'mess'])
        ->and($registry->dependents('mess'))->toBe([]);
});

it('lets a module use another module only as its manifest says, and only through its contracts and events (a core module\'s also through its models and enums)', function () {
    $registry = app(ModuleRegistry::class);
    $folders = collect($registry->all())->mapWithKeys(fn ($module) => [basename($module->folder) => $module]);
    $broken = [];

    foreach ($folders as $folder => $module) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($module->folder, FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            preg_match_all('/^use App\\\\Modules\\\\(\w+)\\\\(\w+)/m', (string) file_get_contents($file->getPathname()), $uses, PREG_SET_ORDER);

            foreach ($uses as [, $other, $area]) {
                if ($other === $folder) {
                    continue;
                }

                $target = $folders[$other] ?? null;
                $allowed = $target !== null
                    && in_array($target->key, [...$module->requires, ...$module->worksWith], true)
                    && in_array($area, ['Contracts', 'Events'], true);

                // A core module is always there, so no manifest names it: its contracts and events
                // may be used (decision 116), its models read, as document 06 allows, and the enums
                // their attributes are cast to (decision 113).
                $readsCore = $target !== null && $target->isCore() && in_array($area, ['Contracts', 'Events', 'Models', 'Enums'], true);

                if (! $allowed && ! $readsCore) {
                    $broken[] = "{$file->getPathname()} uses {$other}\\{$area}";
                }
            }
        }
    }

    expect($broken)->toBe([]);
});
