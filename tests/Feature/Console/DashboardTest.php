<?php

use App\Platform\Console\Dashboard\UsageSummary;
use App\Platform\Console\Subscriptions\Plans;
use App\Platform\Console\Subscriptions\Subscriptions;
use App\Platform\Plans\Enums\BillingUnit;
use App\Platform\Tenancy\Models\School;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
| The console's home page: the platform's figures (decision 77).
*/

beforeEach(function () {
    $this->seedPeople();
    // 10:00 in India on 15 June 2027.
    $this->travelTo(CarbonImmutable::parse('2027-06-15 10:00', 'Asia/Kolkata'));
});

/** A message as the pipeline leaves it, at an instant in India. */
function messageAt(School $school, string $channel, string $status, string $at, int $units = 0, string $cost = '0.00'): void
{
    $owner = DB::connection('owner');
    $batch = $owner->table('message_batches')->insertGetId([
        'ulid' => (string) Str::ulid(), 'organization_id' => $school->organization_id, 'school_id' => $school->id,
        'template_key' => 'test.notice', 'category' => 'service', 'priority' => 'normal', 'channel_order' => json_encode([$channel]),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $owner->table('messages')->insert([
        'ulid' => (string) Str::ulid(), 'organization_id' => $school->organization_id, 'school_id' => $school->id,
        'message_batch_id' => $batch, 'template_key' => 'test.notice', 'recipient_type' => 'user', 'recipient_id' => 1,
        'recipient_name' => 'Ramesh Kumar', 'channel' => $channel, 'language' => 'en', 'status' => $status,
        'units' => $units, 'cost' => $cost, 'created_at' => CarbonImmutable::parse($at, 'Asia/Kolkata')->utc(),
    ]);
}

it('counts organizations and schools by status, leaving out deleted ones', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    $this->trustB->forceFill(['status' => 'suspended'])->saveQuietly();
    School::on('platform')->whereKey($this->madurai->id)->update(['status' => 'setup']);

    $data = $meena->get('/api/v1/platform/dashboard')->assertOk()->json('data');

    expect($data['organizations']['organizations'])->toMatchArray(['active' => 1, 'suspended' => 1, 'pending' => 0])
        ->and($data['organizations']['organizations'])->not->toHaveKey('deleted')
        ->and($data['organizations']['schools'])->toBe(['setup' => 1, 'active' => 2, 'closed' => 0])
        ->and($data['implementation'])->toMatchArray(['schools' => 1, 'blocking_open' => 20, 'overdue' => 0])
        ->and($data['support'])->toBe(['running' => 0, 'last_30_days' => 0]);
});

it('adds up yearly revenue from fixed-price subscriptions, and counts per-student ones apart', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    $yearly = app(Plans::class)->save(null, ['code' => 'campus', 'name' => 'Campus', 'billing_unit' => BillingUnit::PerYear, 'price' => '120000.00', 'trial_days' => 30, 'is_sample' => false, 'is_active' => true], []);
    $perStudent = $this->makePlan('standard');

    $this->subscribe($this->trustA, $yearly, CarbonImmutable::parse('2028-03-31'));
    $this->subscribe($this->trustB, $perStudent, CarbonImmutable::parse('2027-07-05'));
    $third = $this->makeOrganization('kaveri-society', 'Kaveri Educational Society');
    $this->subscribe($third, $yearly);

    $subscriptions = $meena->get('/api/v1/platform/dashboard')->assertOk()->json('data.subscriptions');

    expect($subscriptions)->toMatchArray([
        'current' => ['trial' => 1, 'active' => 2, 'grace' => 0],
        'arr' => '120000.00',
        'mrr' => '10000.00',
        'per_student_count' => 1,
        'lapsed' => 0,
        'churned' => 0,
    ])
        // Bharathi's paid period ends within 30 days; Kaveri's trial within 14 would not (30 days from today).
        ->and($subscriptions['ending_count'])->toBe(1)
        ->and($subscriptions['ending'][0])->toMatchArray(['organization' => ['id' => $this->trustB->ulid, 'name' => 'Bharathi Educational Society'], 'status' => 'active', 'on' => '2027-07-05']);
});

it('counts organizations lost in the last 90 days, paid ones apart from trials never taken up', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    $plan = $this->makePlan('standard');
    $this->subscribe($this->trustA, $plan, CarbonImmutable::parse('2027-06-30'));
    $trial = $this->subscribe($this->trustB, $plan);

    app(Subscriptions::class)->cancel($this->trustA, 'Moved to another system');
    $trial->forceFill(['status' => 'expired', 'ended_on' => '2027-06-01'])->save();

    $subscriptions = $meena->get('/api/v1/platform/dashboard')->assertOk()->json('data.subscriptions');

    expect($subscriptions)->toMatchArray(['churned' => 1, 'trials_lost' => 1, 'lapsed' => 1, 'churn_days' => 90]);
});

it('summarises messages per day in India and channel, and shows this month up to yesterday', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    messageAt($this->chennai, 'sms', 'delivered', '2027-06-14 23:50', 1, '0.20');
    messageAt($this->chennai, 'sms', 'failed', '2027-06-14 08:00', 1, '0.00');
    messageAt($this->coimbatore, 'sms', 'sent', '2027-06-03 09:00', 2, '0.40');
    messageAt($this->coimbatore, 'whatsapp', 'skipped', '2027-06-03 09:00');
    messageAt($this->chennai, 'sms', 'read', '2027-05-31 23:59', 1, '0.20');
    // Today is not counted until tonight.
    messageAt($this->chennai, 'sms', 'sent', '2027-06-15 00:10', 1, '0.20');

    expect(app(UsageSummary::class)->run())->toBe(UsageSummary::CATCH_UP_DAYS);
    // Only the recent days are counted again the next time.
    expect(app(UsageSummary::class)->run())->toBe(UsageSummary::RECENT_DAYS);

    $usage = $meena->get('/api/v1/platform/dashboard')->assertOk()->json('data.usage');

    expect($usage['up_to'])->toBe('2027-06-14')
        ->and($usage['month'])->toBe('2027-06')
        ->and($usage['this_month']['sms'])->toBe(['sent' => 2, 'failed' => 1, 'skipped' => 0, 'units' => 4, 'cost' => '0.60'])
        ->and($usage['this_month']['whatsapp'])->toMatchArray(['sent' => 0, 'skipped' => 1])
        ->and($usage['last_month']['sms'])->toMatchArray(['sent' => 1, 'cost' => '0.20']);
});

it('shows each section only to those who may open its page', function () {
    $finance = $this->signInToConsole($this->meena, ['platform_finance']);
    $data = $finance->get('/api/v1/platform/dashboard')->assertOk()->json('data');
    // Finance: organizations, subscriptions and usage, and the implementation tracker; no sign-ups or support.
    expect(array_keys($data))->toBe(['organizations', 'subscriptions', 'usage', 'implementation']);

    $this->switchConsoleRole($this->membershipOf($this->meena), 'channel_partner');
    $finance->get('/api/v1/platform/dashboard')->assertForbidden();

    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->get('/api/v1/platform/dashboard')->assertForbidden();
});

it('keeps platform usage totals from the application role', function () {
    expect(fn () => $this->inSchool($this->chennai, fn () => DB::table('platform_usage_days')->count()))
        ->toThrow(QueryException::class);
});
