<?php

namespace Database\Seeders\Demo;

use App\Platform\Console\Subscriptions\Plans;
use App\Platform\Console\Subscriptions\Subscriptions;
use App\Platform\Plans\Enums\BillingUnit;
use App\Platform\Plans\Models\Plan;
use App\Platform\Tenancy\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Three sample plans, named as samples until the product owner sets real prices (decision 7),
 * and a subscription for each demo organization (decision 73).
 */
class DemoPlansSeeder extends Seeder
{
    public function run(Plans $plans, Subscriptions $subscriptions): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo data must never be loaded in production.');
        }

        if (Plan::on('platform')->exists()) {
            // Sample plans from an earlier seed: a module added since is included as below.
            foreach (['sample-standard', 'sample-premium'] as $code) {
                $plan = Plan::on('platform')->where('code', $code)->where('is_sample', true)->first();
                if ($plan !== null) {
                    $plans->save($plan, [], ['fees' => ['enabled' => true]]);
                }
            }

            return;
        }

        $sample = fn (string $code, string $name, string $description, string $price, array $features) => $plans->save(null, [
            'code' => $code,
            'name' => $name,
            'description' => $description,
            'billing_unit' => BillingUnit::PerStudentYear,
            'price' => $price,
            'trial_days' => 30,
            'is_sample' => true,
            'is_active' => true,
        ], $features);

        $basic = $sample('sample-basic', 'Basic (sample)', 'One school, email and SMS.', '300.00', [
            'schools' => ['limit' => 1], 'storage_gb' => ['limit' => 10],
            'custom_domains' => ['enabled' => false], 'whatsapp' => ['enabled' => false], 'voice' => ['enabled' => false],
            'fees' => ['enabled' => false],
        ]);
        $standard = $sample('sample-standard', 'Standard (sample)', 'Up to three schools, WhatsApp and a custom domain.', '450.00', [
            'schools' => ['limit' => 3], 'storage_gb' => ['limit' => 50],
            'custom_domains' => ['enabled' => true], 'whatsapp' => ['enabled' => true], 'voice' => ['enabled' => false],
            'fees' => ['enabled' => true],
        ]);
        $sample('sample-premium', 'Premium (sample)', 'Any number of schools and every channel.', '650.00', [
            'schools' => ['limit' => null], 'storage_gb' => ['limit' => 200],
            'custom_domains' => ['enabled' => true], 'whatsapp' => ['enabled' => true], 'voice' => ['enabled' => true],
            'fees' => ['enabled' => true],
        ]);

        // Sri Vidya pays for the financial year; Bharathi is trying the Basic plan.
        $trust = Organization::on('platform')->where('slug', 'sri-vidya-trust')->firstOrFail();
        $society = Organization::on('platform')->where('slug', 'bharathi-society')->firstOrFail();
        $subscriptions->start($trust, $standard, CarbonImmutable::parse('2028-03-31', 'Asia/Kolkata'), null, 'Demo data');
        $subscriptions->start($society, $basic, null, null, 'Demo data');
    }
}
