<?php

namespace App\Platform\Console\Http\Controllers;

use App\Platform\Console\Http\Requests\ChangeSubscriptionRequest;
use App\Platform\Console\Http\Requests\FeatureOverrideRequest;
use App\Platform\Console\Http\Requests\ReasonRequest;
use App\Platform\Console\Http\Requests\RenewSubscriptionRequest;
use App\Platform\Console\Http\Requests\StartSubscriptionRequest;
use App\Platform\Console\Subscriptions\FeatureOverrides;
use App\Platform\Console\Subscriptions\OrganizationPlan;
use App\Platform\Console\Subscriptions\Subscriptions;
use App\Platform\Plans\Models\Plan;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/** One organization's subscription and what its plan allows (decision 73). */
class SubscriptionController
{
    public function __construct(
        private readonly OrganizationPlan $plans,
        private readonly Subscriptions $subscriptions,
        private readonly FeatureOverrides $overrides,
    ) {}

    public function show(string $organization): JsonResponse
    {
        return $this->respond(OrganizationController::find($organization));
    }

    public function store(StartSubscriptionRequest $request, string $organization): JsonResponse
    {
        $row = OrganizationController::find($organization);
        $paid = $request->validated('mode') === 'paid';

        $this->subscriptions->start(
            $row,
            $this->plan((string) $request->validated('plan')),
            $paid ? CarbonImmutable::parse((string) $request->validated('ends_on'), 'Asia/Kolkata') : null,
            $request->validated('price'),
            (string) $request->validated('reason'),
        );

        return $this->respond($row, 201);
    }

    public function update(ChangeSubscriptionRequest $request, string $organization): JsonResponse
    {
        $row = OrganizationController::find($organization);
        $plan = $request->validated('plan');
        $trial = $request->validated('trial_ends_on');

        $this->subscriptions->change(
            $row,
            $plan === null ? null : $this->plan((string) $plan),
            $request->validated('price'),
            $trial === null ? null : CarbonImmutable::parse((string) $trial, 'Asia/Kolkata'),
            (string) $request->validated('reason'),
        );

        return $this->respond($row);
    }

    public function renew(RenewSubscriptionRequest $request, string $organization): JsonResponse
    {
        $row = OrganizationController::find($organization);
        $this->subscriptions->renew($row, CarbonImmutable::parse((string) $request->validated('ends_on'), 'Asia/Kolkata'), (string) $request->validated('reason'));

        return $this->respond($row);
    }

    public function cancel(ReasonRequest $request, string $organization): JsonResponse
    {
        $row = OrganizationController::find($organization);
        $this->subscriptions->cancel($row, (string) $request->validated('reason'));

        return $this->respond($row);
    }

    public function setOverride(FeatureOverrideRequest $request, string $organization): JsonResponse
    {
        $row = OrganizationController::find($organization);
        /** @var bool|int|null $value */
        $value = $request->validated('value');
        $this->overrides->set($row, (string) $request->validated('feature'), $this->school($row, $request->validated('school')), $value, (string) $request->validated('reason'));

        return $this->respond($row);
    }

    public function removeOverride(FeatureOverrideRequest $request, string $organization): JsonResponse
    {
        $row = OrganizationController::find($organization);
        $this->overrides->remove($row, (string) $request->validated('feature'), $this->school($row, $request->validated('school')), (string) $request->validated('reason'));

        return $this->respond($row);
    }

    private function respond(Organization $organization, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->plans->present($organization)], $status);
    }

    private function plan(string $ulid): Plan
    {
        return Plan::on('platform')->where('ulid', $ulid)->first() ?? throw ValidationException::withMessages(['plan' => __('console.plans.unknown')]);
    }

    private function school(Organization $organization, mixed $ulid): ?School
    {
        if ($ulid === null) {
            return null;
        }

        return School::on('platform')->where('organization_id', $organization->id)->where('ulid', (string) $ulid)->first()
            ?? throw ValidationException::withMessages(['school' => __('console.overrides.unknown_school')]);
    }
}
