<?php

namespace App\Platform\Modules\Http\Controllers;

use App\Platform\Modules\Exceptions\ModuleSwitchRefused;
use App\Platform\Modules\Http\Requests\SwitchModuleOffRequest;
use App\Platform\Modules\Http\Requests\SwitchModuleOnRequest;
use App\Platform\Modules\Models\SchoolFeaturePeriod;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Modules\Modules;
use App\Platform\Modules\SwitchOffFinding;
use App\Platform\Plans\PlanFeatureRegistry;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;

/**
 * Settings → Modules: which modules, and parts of modules, this school uses (decision 80).
 * Always the school of this address; at an organization's address there is nothing to switch.
 */
class ModuleController
{
    public function __construct(
        private readonly Modules $modules,
        private readonly ModuleRegistry $registry,
        private readonly PlanFeatureRegistry $features,
        private readonly Tenancy $tenancy,
    ) {}

    public function index(): JsonResponse
    {
        $this->expectSchool();
        $since = SchoolFeaturePeriod::query()->whereNull('ended_at')->pluck('started_at', 'feature');

        $rows = array_map(fn (string $key) => [
            'key' => $key,
            'kind' => $this->registry->has($key) ? 'module' : 'part',
            // A part belongs to its module, and is shown under it.
            'module' => $this->registry->has($key) ? $key : $this->features->get($key)['module'],
            'on' => $this->modules->enabled($key),
            'available' => $this->modules->available($key),
            'since' => isset($since[$key]) ? $since[$key]->toIso8601String() : null,
            'requires' => $this->registry->has($key) ? $this->registry->get($key)->requires : [],
            'works_with' => $this->registry->has($key) ? $this->registry->get($key)->worksWith : [],
            'missing' => $this->modules->missingFor($key),
            'needed_by' => $this->modules->dependentsOf($key),
        ], $this->modules->switchable());

        return response()->json(['data' => $rows]);
    }

    /** What switching off would meet, shown before the person confirms. */
    public function review(string $key): JsonResponse
    {
        $this->expectSchool();
        $this->expectKnown($key);
        $review = $this->modules->review($key);

        return response()->json(['data' => [
            'key' => $key,
            'needed_by' => $review['needed_by'],
            'blocks' => array_map(fn (SwitchOffFinding $f) => $f->toArray(), $review['blocks']),
            'warnings' => array_map(fn (SwitchOffFinding $f) => $f->toArray(), $review['warnings']),
        ]]);
    }

    public function switchOn(SwitchModuleOnRequest $request, string $key): JsonResponse
    {
        $this->expectSchool();
        $this->expectKnown($key);

        try {
            $switched = $request->boolean('with_requirements')
                ? $this->modules->switchOnWithRequirements($key)
                : $this->switchOnAlone($key);
        } catch (ModuleSwitchRefused $refused) {
            throw $this->refusal($refused);
        }

        return response()->json(['data' => ['switched_on' => $switched]]);
    }

    public function switchOff(SwitchModuleOffRequest $request, string $key): JsonResponse
    {
        $this->expectSchool();
        $this->expectKnown($key);

        try {
            $this->modules->switchOff($key, (string) $request->string('reason'));
        } catch (ModuleSwitchRefused $refused) {
            throw $this->refusal($refused);
        }

        return response()->json(['data' => ['switched_off' => [$key]]]);
    }

    /** @return list<string> */
    private function switchOnAlone(string $key): array
    {
        if ($this->modules->enabled($key)) {
            return [];
        }

        $this->modules->switchOn($key);

        return [$key];
    }

    /** The screen names the modules in the way: their labels are in its own language files. */
    private function refusal(ModuleSwitchRefused $refused): HttpResponseException
    {
        $message = __("modules.refused.{$refused->reason}");

        return new HttpResponseException(response()->json([
            'message' => $message,
            'errors' => ['module' => [$message]],
            'code' => $refused->reason,
            'modules' => $refused->modules,
        ], 422));
    }

    private function expectSchool(): void
    {
        abort_unless($this->tenancy->require()->isSchool(), 404);
    }

    private function expectKnown(string $key): void
    {
        abort_unless(in_array($key, $this->modules->switchable(), true), 404);
    }
}
