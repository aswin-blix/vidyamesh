<?php

namespace App\Platform\Console\Subscriptions;

use App\Platform\Files\Enums\ScanStatus;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Plans\EntitlementSnapshot;
use App\Platform\Plans\Enums\SubscriptionStatus;
use App\Platform\Plans\FeatureRows;
use App\Platform\Plans\Models\FeatureOverride;
use App\Platform\Plans\Models\PlanFeature;
use App\Platform\Plans\Models\Subscription;
use App\Platform\Plans\PlanFeatureRegistry;
use App\Platform\Tenancy\Enums\SchoolStatus;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use Carbon\CarbonImmutable;

/** One organization's plan, overrides and use, read across tenants for the console (decision 73). */
final class OrganizationPlan
{
    public function __construct(private readonly PlanFeatureRegistry $registry) {}

    /** Today's date in India, which is what dates on a subscription mean. */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Kolkata')->startOfDay();
    }

    public static function graceDays(): int
    {
        return max(0, (int) config('plans.grace_days', 15));
    }

    public function current(Organization $organization): ?Subscription
    {
        return Subscription::on('platform')->with('plan')->where('organization_id', $organization->id)
            ->whereIn('status', SubscriptionStatus::currentValues())->first();
    }

    public function latest(Organization $organization): ?Subscription
    {
        return Subscription::on('platform')->with('plan')->where('organization_id', $organization->id)->orderByDesc('id')->first();
    }

    public function snapshot(Organization $organization): EntitlementSnapshot
    {
        $subscription = $this->latest($organization);
        $planFeatures = $subscription === null ? [] : PlanFeature::on('platform')->with('feature')->where('plan_id', $subscription->plan_id)->get();
        $overrides = $subscription === null ? [] : FeatureOverride::on('platform')->with('feature')->where('organization_id', $organization->id)->get();

        return EntitlementSnapshot::build($subscription, $planFeatures, $overrides, $this->registry);
    }

    public function schoolsInUse(Organization $organization): int
    {
        return School::on('platform')->where('organization_id', $organization->id)->where('status', '<>', SchoolStatus::Closed->value)->count();
    }

    public function storageBytes(Organization $organization): int
    {
        return (int) StoredFile::on('platform')->where('organization_id', $organization->id)
            ->whereNotNull('uploaded_at')->where('scan_status', '<>', ScanStatus::Infected->value)->sum('size_bytes');
    }

    /** @return array<string, mixed> */
    public function present(Organization $organization): array
    {
        $snapshot = $this->snapshot($organization);
        $schools = School::on('platform')->where('organization_id', $organization->id)->orderBy('name')->get()
            ->mapWithKeys(fn (School $s) => [$s->id => ['id' => $s->ulid, 'name' => $s->name]])->all();
        $history = Subscription::on('platform')->with('plan')->where('organization_id', $organization->id)->orderByDesc('id')->get();

        return [
            'managed' => $snapshot->managed(),
            'subscription' => FeatureRows::subscription($this->current($organization)),
            'history' => $history->map(fn (Subscription $s) => FeatureRows::subscription($s))->all(),
            'features' => FeatureRows::present($snapshot, $this->registry, FeatureRows::usage($this->schoolsInUse($organization), $this->storageBytes($organization)), $schools, withOverrides: true),
            'grace_days' => self::graceDays(),
        ];
    }
}
