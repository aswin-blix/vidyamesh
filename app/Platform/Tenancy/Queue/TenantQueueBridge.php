<?php

namespace App\Platform\Tenancy\Queue;

use App\Platform\Tenancy\Exceptions\MissingTenantContext;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Queue\Job;

/**
 * Carries the tenant context with every queued job.
 *
 * When a job is dispatched, the current context is written into its payload.
 * Before the job runs, that context is restored (in PHP and on the database
 * session); afterwards the worker returns to what it had before, which for a
 * queue worker is nothing.
 *
 * A job dispatched with no context does not run, unless it is a PlatformJob.
 */
final class TenantQueueBridge
{
    /**
     * What was set before each running job, innermost last. Jobs can nest when
     * the queue is synchronous.
     *
     * @var list<?TenantContext>
     */
    private array $previous = [];

    public function __construct(private readonly Application $app) {}

    /** @return array{tenant: array<string, int|string|null>|null} */
    public function payload(): array
    {
        return ['tenant' => $this->tenancy()->current()?->toArray()];
    }

    public function starting(Job $job): void
    {
        $payload = $job->payload();
        $tenant = $payload['tenant'] ?? null;
        $class = $job->resolveName();

        if (is_array($tenant)) {
            $context = TenantContext::fromArray($tenant);
        } elseif (is_a($class, PlatformJob::class, true)) {
            $context = TenantContext::platform();
        } elseif (! str_starts_with($class, 'Illuminate\\')) {
            throw MissingTenantContext::forJob($class);
        } else {
            // Framework wrappers (queued mail, notifications) with no context run
            // with nothing set: row-level security then hides every tenant row.
            $context = null;
        }

        $tenancy = $this->tenancy();
        $this->previous[] = $tenancy->current();
        $tenancy->restore($context);
    }

    public function finished(): void
    {
        if ($this->previous === []) {
            return;
        }

        $this->tenancy()->restore(array_pop($this->previous));
    }

    private function tenancy(): Tenancy
    {
        // Resolved each time: the worker replaces scoped services between jobs.
        return $this->app->make(Tenancy::class);
    }
}
