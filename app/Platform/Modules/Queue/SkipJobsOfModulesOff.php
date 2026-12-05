<?php

namespace App\Platform\Modules\Queue;

use App\Platform\Modules\ModuleRegistry;
use App\Platform\Modules\Modules;
use Closure;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\Log;
use ReflectionClass;

/**
 * A pipe on the job bus (decision 80). Every job, queued or not, passes through it when it
 * runs, after the tenant context has been put back. A job of a module that is off in its
 * school is dropped and logged: not run, not failed, not retried. Queued listeners are jobs
 * too, and are judged by the listener's own class.
 */
final class SkipJobsOfModulesOff
{
    public function __construct(private readonly ModuleRegistry $registry, private readonly Modules $modules) {}

    public function handle(object $command, Closure $next): mixed
    {
        $class = $command instanceof CallQueuedListener ? $command->class : $command::class;
        $module = $this->moduleOf($class);

        if ($module !== null && ! $this->modules->serves($module)) {
            Log::info('Job skipped: its module is off in this school.', ['job' => $class, 'module' => $module]);

            return null;
        }

        return $next($command);
    }

    /** The module whose folder holds the class: where it is written decides, not what it says. */
    private function moduleOf(string $class): ?string
    {
        if (str_starts_with($class, 'Illuminate\\') || ! class_exists($class)) {
            return null;
        }

        $file = (new ReflectionClass($class))->getFileName();

        return $file === false ? null : $this->registry->ownerOf(dirname($file));
    }
}
