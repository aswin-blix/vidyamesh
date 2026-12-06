<?php

use App\Modules\SchoolSetup\Enums\AccountingBasis;
use App\Modules\SchoolSetup\Enums\BankAccountType;
use App\Modules\SchoolSetup\Enums\LegalEntityKind;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Console\Implementation\Enums\ItemStatus;
use App\Platform\Console\Implementation\ImplementationTracker;
use App\Platform\Console\Implementation\Models\ImplementationItem;
use App\Platform\Console\Subscriptions\OrganizationPlan;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Tenancy\Models\State;
use Illuminate\Support\Facades\DB;

/*
| The setup wizard (decision 82): each step's parts from the school's own data, and the
| school's checklist item moved forward only when a person marks the step.
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
});

function schoolItem(int $schoolId, string $key): ImplementationItem
{
    return ImplementationItem::on('platform')->where('school_id', $schoolId)->where('key', $key)->sole();
}

it('shows each step with what is required and recommended, and opening it changes nothing', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $steps = $priya->get('/api/v1/setup')->assertOk()->json('data');
    expect(array_column($steps, 'key'))->toBe(['profile', 'legal_entities', 'academic_year'])
        ->and(array_column($steps, 'code'))->toBe(['C1', 'C2', 'C3'])
        ->and(array_column($steps, 'status'))->toBe(['not_started', 'not_started', 'not_started'])
        ->and(array_column($steps, 'ready'))->toBe([false, false, false])
        ->and(array_column($steps, 'can_mark'))->toBe([true, true, true])
        ->and($steps[0]['required'])->toBe(['board' => false, 'address' => false, 'phone' => false, 'logo' => false])
        ->and($steps[0]['recommended'])->toBe(['letterhead' => false, 'signature' => false, 'stamp' => false])
        ->and($steps[2]['marks'])->toBe('in_progress');

    $priya->post('/api/v1/setup/steps/profile/complete')->assertStatus(422)->assertJsonValidationErrors(['step' => __('school_setup.step_not_ready')]);
    expect(schoolItem($this->chennai->id, 'profile_branding')->status)->toBe(ItemStatus::NotStarted)
        ->and(DB::connection('owner')->table('audit_logs')->where('event', 'implementation.updated')->count())->toBe(0);
});

it('marks the profile done once its required parts are in, once, and audits it', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    DB::connection('owner')->table('schools')->where('id', $this->chennai->id)->update([
        'board' => 'state', 'address' => '12, Usman Road, T. Nagar', 'city' => 'Chennai', 'state_id' => State::query()->where('gst_code', '33')->value('id'),
        'pin_code' => '600017', 'phone' => '044 2434 5678', 'branding' => json_encode(['logo' => strtolower((string) str()->ulid())]),
    ]);

    $step = $priya->get('/api/v1/setup')->json('data.0');
    expect($step['ready'])->toBeTrue()->and($step['recommended'])->toBe(['letterhead' => false, 'signature' => false, 'stamp' => false]);

    $priya->post('/api/v1/setup/steps/profile/complete')->assertOk()
        ->assertJsonPath('data.status', 'done')->assertJsonPath('data.done_on', OrganizationPlan::today()->toDateString());
    $priya->post('/api/v1/setup/steps/profile/complete')->assertOk()->assertJsonPath('data.status', 'done');

    $audit = DB::connection('owner')->table('audit_logs')->where('event', 'implementation.updated')->sole();
    expect($audit->user_id)->toBe($this->priya->id)
        ->and($audit->school_id)->toBe($this->chennai->id)
        ->and(json_decode($audit->new_values, true))->toMatchArray(['status' => 'done', 'item' => 'profile_branding']);
});

it('marks legal entities done when the go-live check passes, and the academic year only in progress', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $this->inOrganization($this->trustA, function () {
        $entity = LegalEntity::query()->create(['name' => 'Sri Vidya Educational Trust', 'kind' => LegalEntityKind::Trust, 'accounting_basis' => AccountingBasis::Accrual]);
        $account = new BankAccount(['legal_entity_id' => $entity->id, 'bank_name' => 'State Bank of India', 'ifsc' => 'SBIN0001234', 'account_type' => BankAccountType::Current]);
        $account->setNumber('30214567890');
        $account->save();
    });
    $priya->post('/api/v1/setup/steps/legal_entities/complete')->assertOk()->assertJsonPath('data.status', 'done');

    $priya->post('/api/v1/setup/steps/academic_year/complete')->assertStatus(422);
    $year = $priya->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'])->json('data.id');
    $priya->post("/api/v1/academic-years/{$year}/activate")->assertOk();
    $step = $priya->post('/api/v1/setup/steps/academic_year/complete')->assertOk()->json('data');
    expect($step)->toMatchArray(['status' => 'in_progress', 'done_on' => null, 'required' => ['current_year' => true], 'recommended' => ['terms' => false]]);

    // Once Vidyamesh staff mark it done (holidays in), the wizard never moves it back.
    $this->inSchool($this->chennai, fn () => app(ImplementationTracker::class)->markFromSetup($this->chennai, 'academic_year', ItemStatus::Done));
    $priya->post('/api/v1/setup/steps/academic_year/complete')->assertOk()->assertJsonPath('data.status', 'done');
});

it('leaves an item marked not needed alone, and lets the wizard mark only its own items forward', function () {
    ImplementationItem::on('platform')->where('school_id', $this->chennai->id)->where('key', 'entities_banks')->update(['status' => 'not_needed']);
    $this->inOrganization($this->trustA, function () {
        $entity = LegalEntity::query()->create(['name' => 'Sri Vidya Educational Trust', 'kind' => LegalEntityKind::Trust, 'accounting_basis' => AccountingBasis::Cash]);
        $account = new BankAccount(['legal_entity_id' => $entity->id, 'bank_name' => 'Indian Bank', 'ifsc' => 'IDIB000M012', 'account_type' => BankAccountType::Current]);
        $account->setNumber('6123452468');
        $account->save();
    });
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')->post('/api/v1/setup/steps/legal_entities/complete')->assertOk()->assertJsonPath('data.status', 'not_needed');

    $tracker = app(ImplementationTracker::class);
    expect(fn () => $tracker->markFromSetup($this->chennai, 'go_live_checks', ItemStatus::Done))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $tracker->markFromSetup($this->chennai, 'profile_branding', ItemStatus::NotStarted))->toThrow(InvalidArgumentException::class);
});

it('is only for those who set up the school, and only for its own address', function () {
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')->post('/api/v1/setup/steps/payroll/complete')->assertNotFound();

    $karthik = $this->makeUser('Karthik Subramanian', email: 'karthik@srividya.example');
    $this->grant($karthik, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($karthik, $this->chennai, ['vice_principal']);
    $vp = $this->signIn(self::HOST_CHENNAI, 'karthik@srividya.example');
    $vp->get('/api/v1/setup')->assertForbidden();
    $vp->post('/api/v1/setup/steps/profile/complete')->assertForbidden();

    // Bharathi's principal marks Bharathi's items, never Chennai's.
    $this->giveRoles($this->arun, $this->coimbatore, ['principal']);
    $this->signIn(self::HOST_COIMBATORE, '9988776655')->get('/api/v1/setup')->assertOk()->assertJsonPath('data.0.status', 'not_started');
    expect(ImplementationItem::on('platform')->where('status', '!=', 'not_started')->count())->toBe(0);
});
