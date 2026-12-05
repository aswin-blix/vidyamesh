<?php

namespace App\Platform\Console\Dashboard;

use App\Platform\Console\Implementation\ImplementationTracker;
use App\Platform\Console\SignUps\Enums\SignUpStatus;
use App\Platform\Console\SignUps\Models\SignUp;
use App\Platform\Console\Subscriptions\OrganizationPlan;
use App\Platform\Identity\Models\Impersonation;
use App\Platform\Identity\Models\User;
use App\Platform\Plans\Enums\BillingUnit;
use App\Platform\Plans\Enums\SubscriptionStatus;
use App\Platform\Plans\Models\Subscription;
use App\Platform\Tenancy\Enums\OrganizationStatus;
use App\Platform\Tenancy\Enums\SchoolStatus;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * The console's home page (decision 77). Each section is computed only for someone who holds the
 * permission of the page it summarises, so the dashboard shows nobody more than those pages do.
 * Platform tables are small and read live; messages come from the nightly usage summary.
 */
final class PlatformDashboard
{
    /** Days ahead in which an ending paid period or trial is listed. */
    public const PAID_ENDING_DAYS = 30;

    public const TRIAL_ENDING_DAYS = 14;

    /** The window for organizations lost. */
    public const CHURN_DAYS = 90;

    public function __construct(
        private readonly ImplementationTracker $tracker,
        private readonly UsageSummary $usage,
    ) {}

    /** @return array<string, mixed> one key per section the person may see */
    public function for(User $user): array
    {
        $today = OrganizationPlan::today();
        $sections = [];

        if ($user->can('platform.organization.view')) {
            $sections['organizations'] = $this->organizations();
        }
        if ($user->can('platform.subscription.view')) {
            $sections['subscriptions'] = $this->subscriptions($today);
            $sections['usage'] = $this->usage($today);
        }
        if ($user->can('platform.signup.view')) {
            $sections['signups'] = $this->signups();
        }
        if ($user->can('platform.implementation.view')) {
            $sections['implementation'] = $this->implementation();
        }
        if ($user->can('platform.impersonation.start')) {
            $sections['support'] = $this->support();
        }

        return $sections;
    }

    /** @return array{organizations: array<string, int>, schools: array<string, int>} */
    private function organizations(): array
    {
        $organizations = [];
        foreach (OrganizationStatus::cases() as $status) {
            if ($status !== OrganizationStatus::Deleted) {
                $organizations[$status->value] = Organization::on('platform')->where('status', $status->value)->count();
            }
        }

        $schools = [];
        foreach (SchoolStatus::cases() as $status) {
            $schools[$status->value] = School::on('platform')->where('status', $status->value)
                ->whereIn('organization_id', fn (Builder $q) => $q->from('organizations')->select('id')->where('status', '!=', OrganizationStatus::Deleted->value))
                ->count();
        }

        return ['organizations' => $organizations, 'schools' => $schools];
    }

    /** @return array<string, mixed> */
    private function subscriptions(CarbonImmutable $today): array
    {
        $current = [];
        foreach (SubscriptionStatus::currentValues() as $status) {
            $current[$status] = Subscription::on('platform')->where('status', $status)->count();
        }

        $paying = Subscription::on('platform')->toBase()->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Grace->value]);
        $arr = Money::of((string) ((clone $paying)->where('billing_unit', BillingUnit::PerYear->value)->sum('price') ?: '0'), 'INR');
        $perStudent = (clone $paying)->where('billing_unit', BillingUnit::PerStudentYear->value)->count();

        // Organizations still on the platform with no current subscription.
        $withoutCurrent = fn () => Organization::on('platform')->toBase()
            ->whereNotIn('status', [OrganizationStatus::Deleted->value])
            ->whereNotExists(fn (Builder $q) => $q->from('subscriptions')->whereColumn('subscriptions.organization_id', 'organizations.id')->whereIn('status', SubscriptionStatus::currentValues()));

        $lapsed = $withoutCurrent()->whereExists(fn (Builder $q) => $q->from('subscriptions')->whereColumn('subscriptions.organization_id', 'organizations.id')
            ->where('status', SubscriptionStatus::Expired->value))->count();

        $since = $today->subDays(self::CHURN_DAYS)->toDateString();
        $ended = fn (bool $paid) => $withoutCurrent()->whereExists(fn (Builder $q) => $q->from('subscriptions')->whereColumn('subscriptions.organization_id', 'organizations.id')
            ->whereIn('status', [SubscriptionStatus::Expired->value, SubscriptionStatus::Cancelled->value])
            ->where('ended_on', '>=', $since)
            // A paid period has an end date; a trial has none.
            ->when($paid, fn (Builder $q) => $q->whereNotNull('ends_on'), fn (Builder $q) => $q->whereNull('ends_on')))->count();

        $ending = Subscription::on('platform')->with('plan')
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('status', SubscriptionStatus::Active->value)->where('ends_on', '<=', $today->addDays(self::PAID_ENDING_DAYS)->toDateString()))
                ->orWhere(fn ($q) => $q->where('status', SubscriptionStatus::Trial->value)->where('trial_ends_on', '<=', $today->addDays(self::TRIAL_ENDING_DAYS)->toDateString()))
                ->orWhere('status', SubscriptionStatus::Grace->value))
            ->get()
            ->map(fn (Subscription $s) => [
                'organization_id' => $s->organization_id,
                'status' => $s->status->value,
                'plan' => $s->plan->name,
                'on' => (match ($s->status) {
                    SubscriptionStatus::Trial => $s->trial_ends_on,
                    SubscriptionStatus::Grace => $s->grace_ends_on,
                    default => $s->ends_on,
                })?->toDateString(),
            ])
            ->sortBy('on')->values();

        $names = Organization::on('platform')->whereIn('id', $ending->pluck('organization_id')->all())->get(['id', 'ulid', 'name'])->keyBy('id');

        return [
            'current' => $current,
            'lapsed' => $lapsed,
            'arr' => (string) $arr->getAmount(),
            'mrr' => (string) $arr->dividedBy(12, RoundingMode::HalfUp)->getAmount(),
            'per_student_count' => $perStudent,
            'churned' => $ended(true),
            'trials_lost' => $ended(false),
            'churn_days' => self::CHURN_DAYS,
            'ending_count' => $ending->count(),
            'ending' => $ending->take(10)->map(fn (array $row) => [
                'organization' => ['id' => $names[$row['organization_id']]->ulid ?? null, 'name' => $names[$row['organization_id']]->name ?? null],
                'status' => $row['status'],
                'plan' => $row['plan'],
                'on' => $row['on'],
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function usage(CarbonImmutable $today): array
    {
        $yesterday = $today->subDay();
        $monthStart = $yesterday->startOfMonth();
        $lastMonth = $monthStart->subMonth();

        return [
            'up_to' => $this->usage->lastDay(),
            'month' => $monthStart->format('Y-m'),
            'this_month' => $this->usage->totals($monthStart, $yesterday),
            'last_month' => $this->usage->totals($lastMonth, $lastMonth->endOfMonth()),
        ];
    }

    /** @return array{waiting: int, changes_requested: int, oldest_waiting: ?string} */
    private function signups(): array
    {
        $waiting = SignUp::on('platform')->where('status', SignUpStatus::Submitted->value);

        return [
            'waiting' => (clone $waiting)->count(),
            'changes_requested' => SignUp::on('platform')->where('status', SignUpStatus::ChangesRequested->value)->count(),
            'oldest_waiting' => (clone $waiting)->min('submitted_at') === null ? null : CarbonImmutable::parse((string) (clone $waiting)->min('submitted_at'))->toIso8601String(),
        ];
    }

    /** @return array{schools: int, blocking_open: int, overdue: int} */
    private function implementation(): array
    {
        $ids = School::on('platform')->where('status', SchoolStatus::Setup->value)
            ->whereIn('organization_id', fn (Builder $q) => $q->from('organizations')->select('id')->where('status', '!=', OrganizationStatus::Deleted->value))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        $ids = array_values($ids);
        $progress = $this->tracker->progress($ids);

        return [
            'schools' => count($ids),
            'blocking_open' => array_sum(array_column($progress, 'blocking_open')),
            'overdue' => array_sum(array_column($progress, 'overdue')),
        ];
    }

    /** @return array{running: int, last_30_days: int} */
    private function support(): array
    {
        $now = CarbonImmutable::now('UTC');

        return [
            'running' => Impersonation::on('platform')->whereNull('ended_at')->where('expires_at', '>', $now)->count(),
            'last_30_days' => Impersonation::on('platform')->where('started_at', '>=', $now->subDays(30))->count(),
        ];
    }
}
