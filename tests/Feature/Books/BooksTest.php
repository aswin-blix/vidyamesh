<?php

use App\Modules\Books\Models\Account;
use App\Modules\Books\Models\AccountMapping;
use App\Modules\Books\Models\FiscalPeriod;
use App\Modules\SchoolSetup\Enums\AccountingBasis;
use App\Modules\SchoolSetup\Enums\BankAccountType;
use App\Modules\SchoolSetup\Enums\LegalEntityKind;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Browser;
use Tests\TestCase;

/*
| The books of each legal entity (decision 110, Phase 4a M1 part A): set up from the chart of
| accounts template with the entity's bank accounts, April-to-March years of twelve months, the
| chart kept by the Accountant, and a month locked only when the Principal approves.
*/

beforeEach(function () {
    $this->seedPeople();
    $this->travelTo(now()->setDate(2026, 12, 7)->setTime(10, 0));
    $this->giveRoles($this->priya, $this->chennai, ['accountant']);
});

/** Sri Vidya's trust, on the accrual basis, with its State Bank account. */
function booksEntity(TestCase $t, ?string $startsOn = '2026-04-01'): LegalEntity
{
    return (fn () => $this->inOrganization($this->trustA, function () use ($startsOn) {
        $entity = LegalEntity::query()->create(['name' => 'Sri Vidya Educational Trust', 'kind' => LegalEntityKind::Trust,
            'accounting_basis' => AccountingBasis::Accrual, 'books_start_on' => $startsOn]);
        booksBank($entity, 'State Bank of India', '30214567890');

        return $entity;
    }))->call($t);
}

function booksBank(LegalEntity $entity, string $bank, string $number): BankAccount
{
    $account = new BankAccount(['legal_entity_id' => $entity->id, 'bank_name' => $bank, 'branch' => 'T. Nagar', 'ifsc' => 'SBIN0001234', 'account_type' => BankAccountType::Current]);
    $account->setNumber($number);
    $account->save();

    return $account;
}

function booksPrincipal(TestCase $t): Browser
{
    return (function () {
        $principal = $this->makeUser('Meenakshi Sundaram', '9840066666');
        $this->grant($principal, MemberType::Staff, school: $this->chennai);
        $this->giveRoles($principal, $this->chennai, ['principal']);

        return $this->signIn(self::HOST_CHENNAI, '9840066666');
    })->call($t);
}

it('sets up an entity\'s books once: the chart from the template, its bank account, the system keys and the year holding the start', function () {
    $entity = booksEntity($this);
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $before = $priya->get('/api/v1/accounting/books')->assertOk()->json('data.0');
    expect($before)->toMatchArray(['id' => $entity->ulid, 'set_up' => false, 'basis' => 'accrual', 'books_start_on' => '2026-04-01', 'years' => []]);

    $books = $priya->post("/api/v1/accounting/books/{$entity->ulid}")->assertCreated()->json('data.0');
    expect($books['set_up'])->toBeTrue()->and($books['bank_accounts_missing'])->toBe(0)
        ->and($books['years'])->toHaveCount(1)
        ->and($books['years'][0])->toMatchArray(['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31', 'status' => 'open', 'entries' => 0])
        ->and(collect($books['years'][0]['periods'])->pluck('name')->all())->toBe(['Apr 2026', 'May 2026', 'Jun 2026', 'Jul 2026', 'Aug 2026', 'Sep 2026', 'Oct 2026', 'Nov 2026', 'Dec 2026', 'Jan 2027', 'Feb 2027', 'Mar 2027'])
        ->and(collect($books['years'][0]['periods'])->where('ended', true)->count())->toBe(8);

    $chart = collect($priya->get("/api/v1/accounting/books/{$entity->ulid}/accounts")->assertOk()->json('data'));
    expect($chart->pluck('code')->take(6)->all())->toBe(['1000', '1110', '1120', '1210', '1211', '1310'])
        ->and($chart->firstWhere('code', '1211'))->toMatchArray(['name' => 'State Bank of India XXXX7890', 'kind' => 'asset', 'depth' => 2, 'bank' => true, 'keys' => ['bank']])
        ->and($chart->firstWhere('code', '4910'))->toMatchArray(['is_contra' => true, 'kind' => 'income', 'keys' => ['fee_concessions']])
        ->and($chart->firstWhere('code', '1110')['keys'])->toBe(['cash']);
    $keys = $this->inSchool($this->chennai, fn () => AccountMapping::query()->pluck('system_key')->all());
    expect($keys)->toContain('cash', 'fees_receivable', 'unearned_fees', 'general_fund', 'bank_group', 'gateway_group')->toHaveCount(18);

    $priya->post("/api/v1/accounting/books/{$entity->ulid}")->assertStatus(422)
        ->assertJsonValidationErrors(['entity' => __('accounting.already_set_up', ['name' => 'Sri Vidya Educational Trust'])]);

    // A bank account added later is put in the chart when asked.
    $this->inOrganization($this->trustA, fn () => booksBank($entity, 'Indian Bank', '6123452468'));
    expect($priya->get('/api/v1/accounting/books')->json('data.0.bank_accounts_missing'))->toBe(1);
    $priya->post("/api/v1/accounting/books/{$entity->ulid}/bank-accounts")->assertCreated();
    $priya->post("/api/v1/accounting/books/{$entity->ulid}/bank-accounts")->assertOk();
    expect(collect($priya->get("/api/v1/accounting/books/{$entity->ulid}/accounts")->json('data'))->firstWhere('code', '1212')['name'])->toBe('Indian Bank XXXX2468');
});

it('starts the books in the year of the day they start, or today, and adds the next year only when it is near', function () {
    $entity = booksEntity($this, null);
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->post("/api/v1/accounting/books/{$entity->ulid}")->assertCreated()->assertJsonPath('data.0.years.0.name', '2026-27');

    // 2027-28 starts within a year of today; 2028-29 does not.
    $priya->post("/api/v1/accounting/books/{$entity->ulid}/years")->assertCreated()->assertJsonPath('data.0.years.0.name', '2027-28');
    $priya->post("/api/v1/accounting/books/{$entity->ulid}/years")->assertStatus(422)
        ->assertJsonValidationErrors(['entity' => __('accounting.year_too_early', ['year' => '2027-28'])]);

    // Books starting on 1 January belong to the year that began the April before.
    $this->travelTo(now()->setDate(2027, 1, 10));
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $other = $this->inOrganization($this->trustA, fn () => LegalEntity::query()->create(['name' => 'Sri Vidya Transport Services Private Limited', 'kind' => LegalEntityKind::Company, 'books_start_on' => '2027-01-01']));
    $priya->post("/api/v1/accounting/books/{$other->ulid}")->assertCreated();
    expect(collect($priya->get('/api/v1/accounting/books')->json('data'))->firstWhere('id', $other->ulid)['years'][0]['name'])->toBe('2026-27');
});

it('keeps the chart: accounts under a group of the same kind, codes unique, and an account a rule uses always active', function () {
    $entity = booksEntity($this);
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->post("/api/v1/accounting/books/{$entity->ulid}")->assertCreated();
    $chart = fn () => collect($priya->get("/api/v1/accounting/books/{$entity->ulid}/accounts")->json('data'));
    $income = $chart()->firstWhere('code', '4000')['id'];
    $url = "/api/v1/accounting/books/{$entity->ulid}/accounts";

    $added = collect($priya->post($url, ['code' => '4140', 'name' => 'Computer Lab Fees', 'parent' => $income])->assertCreated()->json('data'))->firstWhere('code', '4140');
    expect($added)->toMatchArray(['kind' => 'income', 'is_group' => false, 'is_active' => true, 'parent' => $income, 'keys' => []]);
    $priya->post($url, ['code' => '4140', 'name' => 'Lab Fees', 'parent' => $income])->assertStatus(422)
        ->assertJsonValidationErrors(['code' => __('accounting.code_taken', ['code' => '4140'])]);
    // Only a group holds accounts.
    $priya->post($url, ['code' => '4150', 'name' => 'Sports Fees', 'parent' => $chart()->firstWhere('code', '4110')['id']])->assertStatus(422)
        ->assertJsonValidationErrors(['parent' => __('accounting.parent_unknown')]);

    // Renamed and moved within its kind, but not to expenses.
    $priya->put("/api/v1/accounting/accounts/{$added['id']}", ['code' => '4140', 'name' => 'Computer Lab and Robotics Fees', 'parent' => $income, 'is_active' => true])->assertOk();
    $priya->put("/api/v1/accounting/accounts/{$added['id']}", ['code' => '4140', 'name' => 'Lab Fees', 'parent' => $chart()->firstWhere('code', '5000')['id'], 'is_active' => true])
        ->assertStatus(422)->assertJsonValidationErrors(['parent' => __('accounting.parent_kind')]);
    $priya->put("/api/v1/accounting/accounts/{$added['id']}", ['code' => '4140', 'name' => 'Computer Lab and Robotics Fees', 'parent' => $income, 'is_active' => false])->assertOk();
    expect($chart()->firstWhere('code', '4140'))->toMatchArray(['name' => 'Computer Lab and Robotics Fees', 'is_active' => false]);

    // The cash account is used by the posting rules; a group with active accounts stays active.
    $cash = $chart()->firstWhere('code', '1110');
    $priya->put("/api/v1/accounting/accounts/{$cash['id']}", ['code' => '1110', 'name' => 'Cash', 'parent' => $cash['parent'], 'is_active' => false])
        ->assertStatus(422)->assertJsonValidationErrors(['is_active' => __('accounting.account_in_use', ['key' => __('accounting.keys.cash')])]);
    $fixed = $chart()->firstWhere('code', '1510');
    $priya->post($url, ['code' => '1520', 'name' => 'Furniture', 'parent' => $fixed['id']])->assertCreated();
    $priya->put("/api/v1/accounting/accounts/{$fixed['id']}", ['code' => '1510', 'name' => 'Fixed Assets', 'parent' => $fixed['parent'], 'is_active' => false])
        ->assertStatus(422)->assertJsonValidationErrors(['is_active' => __('accounting.group_has_accounts')]);

    // A group goes under another group, but not under one of its own.
    $vehicles = collect($priya->post($url, ['code' => '1530', 'name' => 'Vehicles', 'parent' => $fixed['id'], 'is_group' => true])->assertCreated()->json('data'))->firstWhere('code', '1530');
    expect($vehicles['is_group'])->toBeTrue();
    $priya->put("/api/v1/accounting/accounts/{$fixed['id']}", ['code' => '1510', 'name' => 'Fixed Assets', 'parent' => $vehicles['id'], 'is_active' => true])
        ->assertStatus(422)->assertJsonValidationErrors(['parent' => __('accounting.parent_inside')]);

    $events = DB::connection('owner')->table('audit_logs')->where('event', 'like', 'account.%')->pluck('event')->all();
    expect($events)->toContain('account.created', 'account.updated');
});

it('locks a month only after it has ended, in order, and only when the Principal approves; then nothing is posted to it', function () {
    $entity = booksEntity($this);
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $periods = collect($priya->post("/api/v1/accounting/books/{$entity->ulid}")->json('data.0.years.0.periods'))->keyBy('name');
    $lock = fn (string $name) => $priya->post("/api/v1/accounting/periods/{$periods[$name]['id']}/lock", ['reason' => 'Bank reconciliation done']);

    $lock('Dec 2026')->assertStatus(422)->assertJsonValidationErrors(['period' => __('accounting.not_ended', ['period' => 'Dec 2026'])]);
    $lock('May 2026')->assertStatus(422)->assertJsonValidationErrors(['period' => __('accounting.earlier_open', ['earlier' => 'Apr 2026'])]);
    $priya->post("/api/v1/accounting/periods/{$periods['Apr 2026']['id']}/lock", [])->assertStatus(422)->assertJsonValidationErrors(['reason']);

    $lock('Apr 2026')->assertOk()->assertJsonPath('data.0.years.0.periods.0.waiting', true);
    $lock('Apr 2026')->assertStatus(422)->assertJsonValidationErrors(['period' => __('accounting.lock_waiting', ['period' => 'Apr 2026'])]);
    expect($this->inSchool($this->chennai, fn () => FiscalPeriod::query()->where('name', 'Apr 2026')->value('status')->value))->toBe('open');

    // The Accountant cannot approve their own request; the Principal does.
    $waiting = booksPrincipal($this)->get('/api/v1/approvals?box=waiting')->json('data');
    expect($waiting)->toHaveCount(1)->and($waiting[0]['title'])->toBe(__('accounting.lock_title', ['period' => 'Apr 2026', 'entity' => 'Sri Vidya Educational Trust']));
    $priya->post("/api/v1/approvals/{$waiting[0]['id']}/approve")->assertStatus(422);
    $principal = $this->signIn(self::HOST_CHENNAI, '9840066666');
    $principal->post("/api/v1/approvals/{$waiting[0]['id']}/approve")->assertOk();

    $april = collect($priya->get('/api/v1/accounting/books')->json('data.0.years.0.periods'))->firstWhere('name', 'Apr 2026');
    expect($april)->toMatchArray(['status' => 'locked', 'waiting' => false])->and($april['locked_at'])->not->toBeNull();
    $lock('Apr 2026')->assertStatus(422)->assertJsonValidationErrors(['period' => __('accounting.already_locked', ['period' => 'Apr 2026'])]);

    // Locked stays locked, even for the owner of the database.
    expect(fn () => DB::connection('owner')->table('fiscal_periods')->where('name', 'Apr 2026')->update(['status' => 'open']))
        ->toThrow(QueryException::class, 'period_locked');
});

it('lets the Principal and the Chairman look at the books and the Accountant change them, and shares them with every campus of the trust', function () {
    $entity = booksEntity($this);
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')->post("/api/v1/accounting/books/{$entity->ulid}")->assertCreated();

    $principal = booksPrincipal($this);
    $principal->get('/api/v1/accounting/books')->assertOk();
    $principal->get("/api/v1/accounting/books/{$entity->ulid}/accounts")->assertOk();
    $principal->post("/api/v1/accounting/books/{$entity->ulid}/years")->assertForbidden();
    $principal->post("/api/v1/accounting/periods/{$this->inSchool($this->chennai, fn () => FiscalPeriod::query()->value('ulid'))}/lock", ['reason' => 'Done'])->assertForbidden();

    // A school admin is not given the books.
    $admin = $this->makeUser('Kavitha Rajan', '9840077777');
    $this->grant($admin, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($admin, $this->chennai, ['school_admin']);
    $this->signIn(self::HOST_CHENNAI, '9840077777')->get('/api/v1/accounting/books')->assertForbidden();

    // The books are the trust's: Madurai's accountant sees the same, with no module to switch on.
    $this->grant($this->priya, MemberType::Staff, school: $this->madurai);
    $this->giveRoles($this->priya, $this->madurai, ['accountant']);
    expect($this->signIn(self::HOST_MADURAI, 'priya@srividya.example')->get('/api/v1/accounting/books')->assertOk()->json('data.0'))
        ->toMatchArray(['id' => $entity->ulid, 'set_up' => true]);

    // Another organization's entity is not found.
    $other = $this->inOrganization($this->trustB, fn () => LegalEntity::query()->create(['name' => 'Bharathi Educational Society', 'kind' => LegalEntityKind::Society]));
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')->post("/api/v1/accounting/books/{$other->ulid}")->assertNotFound();
    expect($this->inOrganization($this->trustB, fn () => Account::query()->count()))->toBe(0);
});
