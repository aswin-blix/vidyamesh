<?php

use App\Modules\Books\Actions\SetUpBooks;
use App\Modules\Books\Models\Account;
use App\Modules\SchoolSetup\Enums\AccountingBasis;
use App\Modules\SchoolSetup\Enums\BankAccountType;
use App\Modules\SchoolSetup\Enums\LegalEntityKind;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Browser;
use Tests\TestCase;

/*
| Fee groups and fee heads (decision 111, Phase 4a M2 part A): each head collected for a legal
| entity, settling to one of its bank accounts and posted to an account of its books.
*/

beforeEach(function () {
    $this->seedPeople();
    $this->travelTo(now()->setDate(2026, 12, 7)->setTime(10, 0));
    $this->giveRoles($this->priya, $this->chennai, ['accountant']);
    $this->switchModule($this->chennai, 'fees');
    [$this->trust, $this->sbi] = feesEntity($this, 'Sri Vidya Educational Trust', LegalEntityKind::Trust, 'State Bank of India', '30214567890');
    (fn () => app(Tenancy::class)->run(TenantContext::school($this->chennai->organization_id, $this->chennai->id, userId: $this->priya->id),
        fn () => app(SetUpBooks::class)->run($this->trust)))->call($this);
});

/** @return array{0: LegalEntity, 1: BankAccount} an active entity of Sri Vidya's trust with one bank account */
function feesEntity(TestCase $t, string $name, LegalEntityKind $kind, string $bank, string $number): array
{
    return (fn () => $this->inOrganization($this->trustA, function () use ($name, $kind, $bank, $number) {
        $entity = LegalEntity::query()->create(['name' => $name, 'kind' => $kind, 'accounting_basis' => AccountingBasis::Accrual])->refresh();
        $account = new BankAccount(['legal_entity_id' => $entity->id, 'bank_name' => $bank, 'branch' => 'T. Nagar', 'ifsc' => 'SBIN0001234', 'account_type' => BankAccountType::Current]);
        $account->setNumber($number);
        $account->save();

        return [$entity, $account];
    }))->call($t);
}

function feesAccount(TestCase $t, LegalEntity $entity, string $code): string
{
    return (fn () => $this->inSchool($this->chennai, fn () => Account::query()->where('legal_entity_id', $entity->id)->where('code', $code)->value('ulid')))->call($t);
}

function priyaFees(TestCase $t): Browser
{
    return (fn () => $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example'))->call($t);
}

it('adds the usual fee heads in their groups, posted to the template\'s accounts, and leaves those the school has alone', function () {
    $priya = priyaFees($this);
    $page = $priya->get('/api/v1/fees/heads')->assertOk();
    expect($page->json('data.heads'))->toBe([])
        ->and(collect($page->json('meta.entities'))->firstWhere('id', $this->trust->ulid))->toMatchArray(['books_set_up' => true, 'bank_accounts' => [['id' => $this->sbi->ulid, 'label' => 'State Bank of India XXXX7890']]])
        ->and(collect($page->json('meta.usual'))->pluck('key')->all())->toBe(['admission', 'caution_deposit', 'tuition', 'term', 'exam', 'computer', 'activity', 'transport', 'late_fee', 'cheque_bounce']);

    $added = $priya->post('/api/v1/fees/heads/usual', ['legal_entity' => $this->trust->ulid, 'bank_account' => $this->sbi->ulid, 'keys' => ['tuition', 'caution_deposit', 'transport', 'late_fee']])->assertCreated();
    expect($added->json('result'))->toBe(['added' => ['Caution Deposit', 'Tuition Fee', 'Transport Fee', 'Late Fee'], 'skipped' => []])
        ->and(collect($added->json('data.groups'))->pluck('name')->sort()->values()->all())->toBe(['Deposits', 'Fines', 'Transport', 'Tuition']);
    $heads = collect($added->json('data.heads'))->keyBy('name');
    expect($heads['Tuition Fee'])->toMatchArray(['kind' => 'recurring', 'is_pro_rated' => true, 'is_optional' => false, 'allocation_priority' => 20,
        'account' => ['id' => feesAccount($this, $this->trust, '4110'), 'label' => '4110 Tuition Fees'], 'legal_entity' => ['id' => $this->trust->ulid, 'name' => 'Sri Vidya Educational Trust']])
        ->and($heads['Caution Deposit'])->toMatchArray(['kind' => 'deposit', 'account' => ['id' => feesAccount($this, $this->trust, '2130'), 'label' => '2130 Caution and Security Deposits']])
        ->and($heads['Transport Fee'])->toMatchArray(['is_optional' => true, 'is_pro_rated' => true])
        ->and($heads['Late Fee']['kind'])->toBe('fine');
    // The heads come in the order they are settled.
    expect(collect($added->json('data.heads'))->pluck('name')->all())->toBe(['Caution Deposit', 'Tuition Fee', 'Transport Fee', 'Late Fee']);

    // Again, with one more: only the new one is added, in the group that exists.
    $again = $priya->post('/api/v1/fees/heads/usual', ['legal_entity' => $this->trust->ulid, 'bank_account' => $this->sbi->ulid, 'keys' => ['tuition', 'exam']])->assertCreated();
    expect($again->json('result.added'))->toBe(['Examination Fee'])
        ->and(collect($again->json('data.groups'))->where('name', 'Tuition')->first()['heads'])->toBe(2)
        ->and(collect($again->json('meta.usual'))->firstWhere('key', 'tuition')['exists'])->toBeTrue();

    // An account renumbered away from the template's code: that head is skipped and named.
    $this->inSchool($this->chennai, fn () => Account::query()->where('legal_entity_id', $this->trust->id)->where('code', '4120')->firstOrFail()->update(['code' => '4125']));
    expect($priya->post('/api/v1/fees/heads/usual', ['legal_entity' => $this->trust->ulid, 'bank_account' => $this->sbi->ulid, 'keys' => ['admission']])->assertOk()->json('result'))
        ->toBe(['added' => [], 'skipped' => ['Admission Fee']]);
});

it('adds a fee head only for an entity whose books are set up, to its own bank account and an account of the right kind', function () {
    $priya = priyaFees($this);
    [$transport, $hdfc] = feesEntity($this, 'Sri Vidya Transport Services Private Limited', LegalEntityKind::Company, 'HDFC Bank', '50100234567812');
    $tuition = feesAccount($this, $this->trust, '4110');
    $head = fn (array $changes = []) => ['name' => 'Smart Class Fee', 'code' => 'SMART', 'kind' => 'recurring', 'legal_entity' => $this->trust->ulid,
        'bank_account' => $this->sbi->ulid, 'account' => $tuition, 'gst_rate' => null, 'is_optional' => false, 'is_pro_rated' => true, 'allocation_priority' => 25, ...$changes];

    $priya->post('/api/v1/fees/heads', $head(['legal_entity' => $transport->ulid, 'bank_account' => $hdfc->ulid]))->assertStatus(422)
        ->assertJsonValidationErrors(['legal_entity' => __('fees.books_not_set_up', ['name' => 'Sri Vidya Transport Services Private Limited'])]);
    $priya->post('/api/v1/fees/heads', $head(['bank_account' => $hdfc->ulid]))->assertStatus(422)
        ->assertJsonValidationErrors(['bank_account' => __('fees.bank_account_unknown', ['name' => 'Sri Vidya Educational Trust'])]);
    $priya->post('/api/v1/fees/heads', $head(['kind' => 'deposit', 'is_pro_rated' => false]))->assertStatus(422)
        ->assertJsonValidationErrors(['account' => __('fees.account_must_be_liability')]);
    $priya->post('/api/v1/fees/heads', $head(['account' => feesAccount($this, $this->trust, '1110')]))->assertStatus(422)
        ->assertJsonValidationErrors(['account' => __('fees.account_must_be_income')]);
    $priya->post('/api/v1/fees/heads', $head(['kind' => 'one_time']))->assertStatus(422)
        ->assertJsonValidationErrors(['is_pro_rated' => __('fees.pro_rata_recurring_only')]);
    $priya->post('/api/v1/fees/heads', $head(['gst_rate' => '7']))->assertStatus(422)->assertJsonValidationErrors(['gst_rate' => __('fees.gst_rate_invalid')]);

    $created = collect($priya->post('/api/v1/fees/heads', $head(['gst_rate' => '18']))->assertCreated()->json('data.heads'))->firstWhere('name', 'Smart Class Fee');
    expect($created)->toMatchArray(['code' => 'SMART', 'gst_rate' => '18.00', 'is_pro_rated' => true, 'allocation_priority' => 25, 'group' => null]);
    $priya->post('/api/v1/fees/heads', $head(['code' => 'smart2', 'name' => 'smart class fee']))->assertStatus(422)
        ->assertJsonValidationErrors(['name' => __('fees.head_name_taken', ['value' => 'smart class fee'])]);
    $priya->post('/api/v1/fees/heads', $head(['code' => 'smart', 'name' => 'Robotics Fee']))->assertStatus(422)
        ->assertJsonValidationErrors(['code' => __('fees.head_code_taken', ['value' => 'smart'])]);

    // The database checks the entity's own accounts too.
    $theirs = $this->inSchool($this->chennai, fn () => BankAccount::query()->where('ulid', $hdfc->ulid)->value('id'));
    expect(fn () => DB::connection('owner')->table('fee_heads')->where('ulid', $created['id'])->update(['bank_account_id' => $theirs]))
        ->toThrow(QueryException::class, 'fee_head_bank_account_invalid');
});

it('changes, archives and brings back groups and heads, and logs each change', function () {
    $priya = priyaFees($this);
    $page = $priya->post('/api/v1/fees/heads/usual', ['legal_entity' => $this->trust->ulid, 'bank_account' => $this->sbi->ulid, 'keys' => ['tuition', 'exam', 'activity']])->json('data');
    $groups = collect($page['groups'])->keyBy('name');
    $heads = collect($page['heads'])->keyBy('name');

    $priya->post('/api/v1/fees/groups', ['name' => 'tuition'])->assertStatus(422)->assertJsonValidationErrors(['name' => __('fees.group_name_taken', ['name' => 'tuition'])]);
    $other = collect($priya->post('/api/v1/fees/groups', ['name' => 'Annual Charges', 'sort_order' => 5])->assertCreated()->json('data.groups'))->firstWhere('name', 'Annual Charges');

    // The activity fee moves to Annual Charges; Activities, now empty, is archived.
    $activity = $heads['Activity Fee'];
    $priya->put("/api/v1/fees/heads/{$activity['id']}", ['name' => 'Activity Fee', 'group' => $other['id'], 'kind' => 'recurring', 'legal_entity' => $this->trust->ulid,
        'bank_account' => $this->sbi->ulid, 'account' => $activity['account']['id'], 'is_optional' => true, 'allocation_priority' => 60])->assertOk();
    $priya->post("/api/v1/fees/groups/{$groups['Tuition']['id']}/archive")->assertStatus(422)
        ->assertJsonValidationErrors(['group' => __('fees.group_has_heads', ['name' => 'Tuition'])]);
    $after = $priya->post("/api/v1/fees/groups/{$groups['Activities']['id']}/archive")->assertOk()->json('data.groups');
    expect(collect($after)->firstWhere('name', 'Activities')['archived'])->toBeTrue();

    // An archived head lists last, and comes back unless its group is archived.
    $exam = $heads['Examination Fee'];
    $list = $priya->post("/api/v1/fees/heads/{$exam['id']}/archive")->assertOk()->json('data.heads');
    expect(collect($list)->last())->toMatchArray(['name' => 'Examination Fee', 'archived' => true]);
    $priya->post("/api/v1/fees/heads/{$exam['id']}/restore")->assertOk();
    $priya->post("/api/v1/fees/heads/{$activity['id']}/archive")->assertOk();
    $priya->put("/api/v1/fees/groups/{$other['id']}", ['name' => 'Annual Charges', 'sort_order' => 1])->assertOk();
    $priya->post("/api/v1/fees/groups/{$other['id']}/archive")->assertOk();
    $priya->post("/api/v1/fees/heads/{$activity['id']}/restore")->assertStatus(422)
        ->assertJsonValidationErrors(['group' => __('fees.group_archived', ['name' => 'Annual Charges'])]);

    $events = DB::connection('owner')->table('audit_logs')->where('event', 'like', 'fee_%')->pluck('event')->unique()->sort()->values()->all();
    expect($events)->toBe(['fee_group.created', 'fee_group.updated', 'fee_head.created', 'fee_head.updated']);
});

it('lets the Principal, School Admin and Cashier look, only the Accountant change, and keeps fees shut where the module is off', function () {
    priyaFees($this)->post('/api/v1/fees/heads/usual', ['legal_entity' => $this->trust->ulid, 'bank_account' => $this->sbi->ulid, 'keys' => ['tuition']])->assertCreated();

    foreach (['principal' => '9840066666', 'school_admin' => '9840077777', 'cashier' => '9840088888'] as $role => $mobile) {
        $person = $this->makeUser("Test {$role}", $mobile);
        $this->grant($person, MemberType::Staff, school: $this->chennai);
        $this->giveRoles($person, $this->chennai, [$role]);
        $browser = $this->signIn(self::HOST_CHENNAI, $mobile);
        expect($browser->get('/api/v1/fees/heads')->assertOk()->json('data.heads'))->toHaveCount(1);
        $browser->post('/api/v1/fees/groups', ['name' => 'Hostel'])->assertForbidden();
    }

    // Madurai has not switched Fees on.
    $this->grant($this->priya, MemberType::Staff, school: $this->madurai);
    $this->giveRoles($this->priya, $this->madurai, ['accountant']);
    $this->signIn(self::HOST_MADURAI, 'priya@srividya.example')->get('/api/v1/fees/heads')->assertForbidden()->assertJsonPath('code', 'module_off');
});
