<?php

namespace App\Platform\Modules;

use App\Platform\Audit\AuditLogger;
use App\Platform\Modules\Exceptions\ModuleSwitchRefused;
use App\Platform\Modules\Models\SchoolFeaturePeriod;
use App\Platform\Plans\Entitlements;
use App\Platform\Plans\PlanFeatureRegistry;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use WeakMap;

/**
 * Which modules, and switchable parts of modules, are on for the current school (decision 80).
 *
 * On means all of: built (config/features.php), included in the plan (decision 73), switched on
 * by the school, and everything it requires is on too. A core module is always on.
 * Everything optional starts off.
 *
 * This is the one place that answers the question. Permissions, routes and the screen's
 * feature list ask it; a module's own code never asks whether it is on.
 */
final class Modules
{
    /**
     * What was worked out, kept with the tenant context it was worked out in. Every request
     * and every job starts a new context, so nothing carries over from one to the next.
     *
     * @var WeakMap<TenantContext, array{chosen?: list<string>, enabled: array<string, bool>}>
     */
    private WeakMap $memo;

    public function __construct(
        private readonly Tenancy $tenancy,
        private readonly ModuleRegistry $registry,
        private readonly PlanFeatureRegistry $features,
        private readonly AuditLogger $audit,
    ) {
        $this->memo = new WeakMap;
    }

    public function enabled(string $key): bool
    {
        if ($this->registry->has($key) && $this->registry->get($key)->isCore()) {
            return true;
        }

        $this->expectSwitchable($key);
        $scope = $this->scope();

        if ($scope === null) {
            return false;
        }

        if (isset($this->memo[$scope]['enabled'][$key])) {
            return $this->memo[$scope]['enabled'][$key];
        }

        $enabled = $this->work($key);
        // Read after working it out, which may have kept what the school chose and other answers.
        $memo = $this->memo[$scope] ?? ['enabled' => []];
        $memo['enabled'][$key] = $enabled;
        $this->memo[$scope] = $memo;

        return $enabled;
    }

    /**
     * Whether what a module owns can be listed and used right now. Outside a school or an
     * organization (a deploy command, the console's own pages) nothing is held back: the
     * question only has an answer for a school.
     */
    public function serves(string $module): bool
    {
        return $this->scope() === null || $this->enabled($module);
    }

    /**
     * Every optional module and switchable part, with whether it is on here.
     *
     * @return array<string, bool>
     */
    public function all(): array
    {
        $all = [];

        foreach ($this->switchable() as $key) {
            $all[$key] = $this->enabled($key);
        }

        return $all;
    }

    /**
     * Optional modules and the plan flags a school may switch by itself.
     *
     * @return list<string>
     */
    public function switchable(): array
    {
        $parts = array_keys(array_filter($this->features->all(), fn (array $feature) => $feature['school']));

        return array_values(array_unique([...array_keys($this->registry->optional()), ...$parts]));
    }

    /** Whether the plan includes it and it is built: the school may then switch it on. */
    public function available(string $key): bool
    {
        $this->expectSwitchable($key);

        return $this->built($key) && $this->scope() !== null && app(Entitlements::class)->allows($key);
    }

    /**
     * Switch a module or part on for the current school. What it requires must be on already:
     * the screen offers those together, and nothing is switched on unasked.
     */
    public function switchOn(string $key): void
    {
        $this->expectSwitchable($key);
        $context = $this->tenancy->require();

        if (! $context->isSchool()) {
            throw new InvalidArgumentException('A module is switched in a school.');
        }

        if (! $this->built($key)) {
            throw new ModuleSwitchRefused($key, ModuleSwitchRefused::NOT_BUILT);
        }

        if (! app(Entitlements::class)->allows($key)) {
            throw new ModuleSwitchRefused($key, ModuleSwitchRefused::NOT_IN_PLAN);
        }

        $missing = array_values(array_filter($this->needs($key), fn (string $other) => ! $this->enabled($other)));

        if ($missing !== []) {
            throw new ModuleSwitchRefused($key, ModuleSwitchRefused::NEEDS, $missing);
        }

        if (in_array($key, $this->chosen(), true)) {
            return;
        }

        $period = SchoolFeaturePeriod::query()->create(['feature' => $key, 'started_at' => now(), 'started_by' => $context->userId]);
        $this->audit->record('modules.switched_on', $period, null, ['feature' => $key], label: $key);
        $this->forget();
    }

    /**
     * What switching this off would meet: what is on and needs it, work that blocks, and
     * warnings to read first.
     *
     * @return array{needed_by: list<string>, blocks: list<SwitchOffFinding>, warnings: list<SwitchOffFinding>}
     */
    public function review(string $key): array
    {
        $this->expectSwitchable($key);
        $found = $this->registry->has($key) ? app(SwitchOffChecks::class)->review($key) : ['blocks' => [], 'warnings' => []];

        return ['needed_by' => array_values(array_intersect($this->neededBy($key), $this->chosen())), ...$found];
    }

    /**
     * Switch a module or part off for the current school. Refused while something that is on
     * needs it, or while it has unfinished work that would be left hanging.
     */
    public function switchOff(string $key, string $reason): void
    {
        $this->expectSwitchable($key);
        $context = $this->tenancy->require();
        $review = $this->review($key);

        if ($review['needed_by'] !== []) {
            throw new ModuleSwitchRefused($key, ModuleSwitchRefused::NEEDED_BY, $review['needed_by']);
        }

        if ($review['blocks'] !== []) {
            throw new ModuleSwitchRefused($key, ModuleSwitchRefused::BLOCKED);
        }

        $period = SchoolFeaturePeriod::query()->where('feature', $key)->whereNull('ended_at')->first();

        if ($period === null) {
            return;
        }

        $period->update(['ended_at' => now(), 'ended_by' => $context->userId, 'end_reason' => $reason]);
        $this->audit->record('modules.switched_off', $period, ['feature' => $key], null, $reason, label: $key);
        $this->forget();
    }

    /**
     * Switch on, together with whatever it requires that is still off, nearest first. Only
     * after the person agreed to switch on all of them.
     *
     * @return list<string> what was switched on
     */
    public function switchOnWithRequirements(string $key): array
    {
        $this->expectSwitchable($key);
        $needed = $this->registry->has($key) ? $this->registry->requirements($key) : $this->needs($key);
        $switched = [];

        DB::transaction(function () use ($needed, $key, &$switched): void {
            foreach ([...$needed, $key] as $each) {
                if (! $this->enabled($each)) {
                    $this->switchOn($each);
                    $switched[] = $each;
                }
            }
        });

        return $switched;
    }

    /**
     * What must be on for this to be on, directly or through another, that is off now.
     *
     * @return list<string>
     */
    public function missingFor(string $key): array
    {
        $this->expectSwitchable($key);
        $needed = $this->registry->has($key) ? $this->registry->requirements($key) : $this->needs($key);

        return array_values(array_filter($needed, fn (string $other) => ! $this->enabled($other)));
    }

    /**
     * The modules and parts that need this one, for the screen.
     *
     * @return list<string>
     */
    public function dependentsOf(string $key): array
    {
        $this->expectSwitchable($key);

        return $this->neededBy($key);
    }

    /** What was worked out is kept for one request; forget it when a plan or a choice changes. */
    public function forget(): void
    {
        $this->memo = new WeakMap;
    }

    private function work(string $key): bool
    {
        if (! $this->built($key) || ! in_array($key, $this->chosen(), true) || ! app(Entitlements::class)->allows($key)) {
            return false;
        }

        foreach ($this->needs($key) as $other) {
            if (! $this->enabled($other)) {
                return false;
            }
        }

        return true;
    }

    /**
     * What must be on for this to be on: a module's requirements, or a part's own module.
     *
     * @return list<string>
     */
    private function needs(string $key): array
    {
        if ($this->registry->has($key)) {
            return $this->registry->get($key)->requires;
        }

        $owner = $this->features->get($key)['module'];

        return $this->registry->has($owner) && ! $this->registry->get($owner)->isCore() ? [$owner] : [];
    }

    /**
     * The modules and parts that cannot be on without this one.
     *
     * @return list<string>
     */
    private function neededBy(string $key): array
    {
        if (! $this->registry->has($key)) {
            return [];
        }

        $modules = [$key, ...$this->registry->dependents($key)];
        $parts = array_keys(array_filter($this->features->all(), fn (array $feature, string $part) => $feature['school'] && ! $this->registry->has($part) && in_array($feature['module'], $modules, true), ARRAY_FILTER_USE_BOTH));

        return [...$this->registry->dependents($key), ...$parts];
    }

    /**
     * What the school has switched on. At an organization's own address, where there is no
     * one school, it is what any of its schools has switched on.
     *
     * @return list<string>
     */
    private function chosen(): array
    {
        $scope = $this->scope();

        if ($scope === null) {
            return [];
        }

        if (! isset($this->memo[$scope]['chosen'])) {
            /** @var list<string> $chosen */
            $chosen = SchoolFeaturePeriod::query()->whereNull('ended_at')->distinct()->orderBy('feature')->pluck('feature')->values()->all();
            $memo = $this->memo[$scope] ?? ['enabled' => []];
            $memo['chosen'] = $chosen;
            $this->memo[$scope] = $memo;
        }

        return $this->memo[$scope]['chosen'];
    }

    /** A build switch in config/features.php, where there is one (decision 52). */
    private function built(string $key): bool
    {
        return (bool) config("features.{$key}", true);
    }

    /** The context the answer holds for; null outside a school or an organization. */
    private function scope(): ?TenantContext
    {
        $context = $this->tenancy->current();

        return $context === null || $context->isPlatform() ? null : $context;
    }

    private function expectSwitchable(string $key): void
    {
        if ($this->registry->has($key)) {
            if ($this->registry->get($key)->isCore()) {
                throw new InvalidArgumentException("[{$key}] is a core module: always on, never switched.");
            }

            return;
        }

        if (! $this->features->has($key) || ! $this->features->get($key)['school']) {
            throw new InvalidArgumentException("[{$key}] is neither a module nor a part a school can switch.");
        }
    }
}
