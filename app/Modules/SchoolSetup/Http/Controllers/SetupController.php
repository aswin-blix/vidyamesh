<?php

namespace App\Modules\SchoolSetup\Http\Controllers;

use App\Modules\SchoolSetup\Setup\SetupSteps;
use App\Platform\Console\Implementation\ImplementationTracker;
use App\Platform\Console\Implementation\Models\ImplementationItem;
use App\Platform\Tenancy\Models\School;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The setup wizard (decision 82): each step's parts, worked out from the school's data, and the
 * school's own checklist item for it. Opening it writes nothing; a person marks a step done.
 */
class SetupController
{
    public function __construct(private readonly SetupSteps $steps, private readonly ImplementationTracker $tracker) {}

    public function index(Request $request): JsonResponse
    {
        $school = $this->school();
        $items = $this->tracker->items($school)->keyBy('key');

        return response()->json(['data' => array_map(
            fn (string $key) => $this->step($request, $key, $school, $items->get(SetupSteps::definition($key)['item'])),
            SetupSteps::keys(),
        )]);
    }

    public function complete(Request $request, string $step): JsonResponse
    {
        $definition = SetupSteps::definition($step);
        abort_unless($this->allowed($request, $definition['permissions']), 403);

        $school = $this->school();
        if (! $this->steps->ready($step, $school)) {
            throw ValidationException::withMessages(['step' => __('school_setup.step_not_ready')]);
        }

        $item = $this->tracker->markFromSetup($school, $definition['item'], $definition['marks']);

        return response()->json(['data' => $this->step($request, $step, $school, $item)]);
    }

    private function school(): School
    {
        return School::query()->firstOrFail();
    }

    /** @param  list<string>  $permissions */
    private function allowed(Request $request, array $permissions): bool
    {
        $user = $request->user();

        return $user !== null && collect($permissions)->every(fn (string $p) => $user->can($p));
    }

    /** @return array<string, mixed> */
    private function step(Request $request, string $key, School $school, ?ImplementationItem $item): array
    {
        $definition = SetupSteps::definition($key);
        $parts = $this->steps->parts($key, $school);

        return [
            'key' => $key,
            'code' => ImplementationTracker::checklist()[$definition['item']]['code'],
            'status' => $item?->status->value,
            'done_on' => $item?->done_on?->toDateString(),
            'marks' => $definition['marks']->value,
            'required' => $parts['required'],
            'recommended' => $parts['recommended'],
            'ready' => ! in_array(false, $parts['required'], true),
            'can_mark' => $this->allowed($request, $definition['permissions']),
        ];
    }
}
