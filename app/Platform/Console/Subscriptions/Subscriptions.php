<?php

namespace App\Platform\Console\Subscriptions;

use App\Platform\Audit\AuditLogger;
use App\Platform\Console\Actions\ChangeOrganizationStatus;
use App\Platform\Plans\Enums\SubscriptionStatus;
use App\Platform\Plans\Models\Plan;
use App\Platform\Plans\Models\Subscription;
use App\Platform\Tenancy\Enums\OrganizationStatus;
use App\Platform\Tenancy\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Starting, changing, renewing and cancelling an organization's subscription, and the daily
 * move from trial or paid period to grace and then to expired (decision 73).
 *
 * The organization's status follows: grace with the subscription, suspended (read-only) when it
 * expires or is cancelled, active again when it is renewed. A status set by hand for another
 * reason is not touched by the daily move, which only takes active to grace and grace to suspended.
 * Every change carries a reason and is audited.
 */
final class Subscriptions
{
    public function __construct(
        private readonly OrganizationPlan $plans,
        private readonly ChangeOrganizationStatus $status,
        private readonly AuditLogger $audit,
    ) {}

    /** A new subscription for an organization that has none in force: a trial, or paid until a date. */
    public function start(Organization $organization, Plan $plan, ?CarbonImmutable $paidUntil, ?string $price, string $reason): Subscription
    {
        if (! $plan->is_active) {
            throw ValidationException::withMessages(['plan' => __('console.plans.retired')]);
        }

        $today = OrganizationPlan::today();
        $this->expectFuture($paidUntil, $today, 'ends_on');

        $subscription = DB::connection('platform')->transaction(function () use ($organization, $plan, $paidUntil, $price, $today) {
            if ($this->plans->current($organization) !== null) {
                throw ValidationException::withMessages(['plan' => __('console.subscriptions.already')]);
            }

            $subscription = (new Subscription)->setConnection('platform');
            $subscription->forceFill([
                'organization_id' => $organization->id,
                'plan_id' => $plan->id,
                'status' => $paidUntil === null ? SubscriptionStatus::Trial : SubscriptionStatus::Active,
                'billing_unit' => $plan->billing_unit,
                'price' => $price ?? $plan->price,
                'starts_on' => $today,
                'ends_on' => $paidUntil,
                'trial_ends_on' => $paidUntil === null ? $today->addDays($plan->trial_days) : null,
            ])->save();

            return $subscription;
        });

        $this->audit->record('subscription.started', $subscription, null, $this->values($subscription, $plan), $reason, label: $organization->name);
        $this->reactivate($organization, $reason);

        return $subscription;
    }

    /** Another plan or price at once, or a longer trial. Use above a lower limit stays; only growth is refused. */
    public function change(Organization $organization, ?Plan $plan, ?string $price, ?CarbonImmutable $trialEndsOn, string $reason): Subscription
    {
        $subscription = $this->plans->current($organization) ?? throw ValidationException::withMessages(['plan' => __('console.subscriptions.none')]);
        $old = $this->values($subscription, $subscription->plan);
        $extendsTrial = false;

        if ($plan !== null && $plan->id !== $subscription->plan_id) {
            if (! $plan->is_active) {
                throw ValidationException::withMessages(['plan' => __('console.plans.retired')]);
            }
            $subscription->forceFill(['plan_id' => $plan->id, 'billing_unit' => $plan->billing_unit, 'price' => $price ?? $plan->price]);
        } elseif ($price !== null) {
            $subscription->forceFill(['price' => $price]);
        }

        if ($trialEndsOn !== null) {
            // Only a trial that has not been paid for can be lengthened.
            if ($subscription->ends_on !== null) {
                throw ValidationException::withMessages(['trial_ends_on' => __('console.subscriptions.not_trial')]);
            }
            $this->expectFuture($trialEndsOn, OrganizationPlan::today()->subDay(), 'trial_ends_on');
            $subscription->forceFill(['trial_ends_on' => $trialEndsOn, 'status' => SubscriptionStatus::Trial, 'grace_ends_on' => null]);
            $extendsTrial = true;
        }

        if (! $subscription->isDirty()) {
            return $subscription;
        }

        $subscription->save();
        $subscription->load('plan');
        $new = $this->values($subscription, $subscription->plan);
        $changed = array_keys(array_diff_assoc(array_map('strval', $new), array_map('strval', $old)));
        $this->audit->record('subscription.changed', $subscription, array_intersect_key($old, array_flip($changed)), array_intersect_key($new, array_flip($changed)), $reason, label: $organization->name);

        if ($extendsTrial) {
            $this->reactivate($organization, $reason);
        }

        return $subscription;
    }

    /** Paid until a later date: active again, and the organization back in use. Also brings back an expired subscription. */
    public function renew(Organization $organization, CarbonImmutable $paidUntil, string $reason): Subscription
    {
        $subscription = $this->plans->current($organization);

        if ($subscription === null) {
            $latest = $this->plans->latest($organization);
            $subscription = $latest?->status === SubscriptionStatus::Expired ? $latest : null;
        }

        if ($subscription === null) {
            throw ValidationException::withMessages(['ends_on' => __('console.subscriptions.none')]);
        }

        $this->expectFuture($paidUntil, max($subscription->ends_on ?? OrganizationPlan::today(), OrganizationPlan::today()), 'ends_on');
        $old = $this->values($subscription, $subscription->plan);

        $subscription->forceFill(['status' => SubscriptionStatus::Active, 'ends_on' => $paidUntil, 'grace_ends_on' => null, 'ended_on' => null])->save();

        $new = $this->values($subscription, $subscription->plan);
        $changed = array_keys(array_diff_assoc(array_map('strval', $new), array_map('strval', $old)));
        $this->audit->record('subscription.renewed', $subscription, array_intersect_key($old, array_flip($changed)), array_intersect_key($new, array_flip($changed)), $reason, label: $organization->name);
        $this->reactivate($organization, $reason);

        return $subscription;
    }

    /** Ends the subscription today; the organization becomes read-only. */
    public function cancel(Organization $organization, string $reason): Subscription
    {
        $subscription = $this->plans->current($organization) ?? throw ValidationException::withMessages(['reason' => __('console.subscriptions.none')]);
        $old = $subscription->status;

        $subscription->forceFill(['status' => SubscriptionStatus::Cancelled, 'ended_on' => OrganizationPlan::today()])->save();

        $this->audit->record('subscription.cancelled', $subscription, ['status' => $old->value], ['status' => SubscriptionStatus::Cancelled->value], $reason, label: $organization->name);
        $this->suspend($organization, $reason);

        return $subscription;
    }

    /**
     * The daily move (subscriptions:advance). Run in the platform's context, so the audit log
     * records the changes with no person.
     *
     * @return array{grace: int, expired: int}
     */
    public function advance(CarbonImmutable $today): array
    {
        $grace = 0;
        $expired = 0;

        $ending = Subscription::on('platform')->with('plan')
            ->where(fn ($q) => $q->where(fn ($t) => $t->where('status', SubscriptionStatus::Trial->value)->where('trial_ends_on', '<', $today->toDateString()))
                ->orWhere(fn ($a) => $a->where('status', SubscriptionStatus::Active->value)->where('ends_on', '<', $today->toDateString())))
            ->orderBy('id')->get();

        foreach ($ending as $subscription) {
            $wasTrial = $subscription->status === SubscriptionStatus::Trial;
            /** @var CarbonImmutable $ended */
            $ended = $wasTrial ? $subscription->trial_ends_on : $subscription->ends_on;
            $subscription->forceFill(['status' => SubscriptionStatus::Grace, 'grace_ends_on' => $ended->addDays(OrganizationPlan::graceDays())])->save();

            $organization = Organization::on('platform')->findOrFail($subscription->organization_id);
            $reason = __($wasTrial ? 'console.subscriptions.reason_trial_ended' : 'console.subscriptions.reason_period_ended', ['date' => $ended->format('d/m/Y')]);
            $this->audit->record('subscription.grace', $subscription, ['status' => $wasTrial ? 'trial' : 'active'], ['status' => 'grace', 'grace_ends_on' => $subscription->grace_ends_on?->toDateString()], $reason, label: $organization->name);

            if ($organization->status === OrganizationStatus::Active) {
                $this->status->handle($organization, OrganizationStatus::Grace, $reason);
            }
            $grace++;
        }

        $lapsed = Subscription::on('platform')->where('status', SubscriptionStatus::Grace->value)->where('grace_ends_on', '<', $today->toDateString())->orderBy('id')->get();

        foreach ($lapsed as $subscription) {
            $subscription->forceFill(['status' => SubscriptionStatus::Expired, 'ended_on' => $today])->save();

            $organization = Organization::on('platform')->findOrFail($subscription->organization_id);
            $reason = __('console.subscriptions.reason_grace_ended', ['date' => $subscription->grace_ends_on?->format('d/m/Y')]);
            $this->audit->record('subscription.expired', $subscription, ['status' => 'grace'], ['status' => 'expired'], $reason, label: $organization->name);

            if (in_array($organization->status, [OrganizationStatus::Active, OrganizationStatus::Grace], true)) {
                $this->status->handle($organization, OrganizationStatus::Suspended, $reason);
            }
            $expired++;
        }

        return ['grace' => $grace, 'expired' => $expired];
    }

    private function reactivate(Organization $organization, string $reason): void
    {
        $organization = Organization::on('platform')->findOrFail($organization->id);

        if (in_array($organization->status, [OrganizationStatus::Grace, OrganizationStatus::Suspended], true)) {
            $this->status->handle($organization, OrganizationStatus::Active, $reason);
        }
    }

    private function suspend(Organization $organization, string $reason): void
    {
        $organization = Organization::on('platform')->findOrFail($organization->id);

        if (in_array($organization->status, [OrganizationStatus::Active, OrganizationStatus::Grace], true)) {
            $this->status->handle($organization, OrganizationStatus::Suspended, $reason);
        }
    }

    private function expectFuture(?CarbonImmutable $date, CarbonImmutable $after, string $field): void
    {
        if ($date !== null && $date->lessThanOrEqualTo($after)) {
            throw ValidationException::withMessages([$field => __('console.subscriptions.date_after', ['date' => $after->format('d/m/Y')])]);
        }
    }

    /** @return array<string, string|null> */
    private function values(Subscription $subscription, Plan $plan): array
    {
        return [
            'plan' => $plan->code,
            'status' => $subscription->status->value,
            'price' => (string) $subscription->price,
            'billing_unit' => $subscription->billing_unit->value,
            'starts_on' => $subscription->starts_on->toDateString(),
            'ends_on' => $subscription->ends_on?->toDateString(),
            'trial_ends_on' => $subscription->trial_ends_on?->toDateString(),
            'grace_ends_on' => $subscription->grace_ends_on?->toDateString(),
        ];
    }
}
