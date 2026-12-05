<?php

use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Access\PermissionRegistry;
use App\Platform\Identity\Enums\MemberType;
use App\Support\IndianIds;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
| The organization's legal entities and bank accounts (decision 79).
*/

const TRUST_HOST = 'sri-vidya-trust.vidyamesh.localhost';

beforeEach(function () {
    $this->seedPeople();
    $this->addOrganizationHost($this->trustA);
    $this->giveRoles($this->lakshmi, $this->trustA, ['group_admin']);
});

/** @return array<string, mixed> */
function trustEntity(array $changes = []): array
{
    return [
        'name' => 'Sri Vidya Educational Trust',
        'kind' => 'trust',
        'pan' => 'aaats 1234 f',
        'tan' => 'CHES12345A',
        'gstin' => '33AAATS1234F1Z0',
        'registration_no' => 'BK-IV 112/2004, Sub-Registrar, T. Nagar',
        'address' => '14, Bazaar Street, T. Nagar, Chennai 600017',
        'accounting_basis' => 'accrual',
        'books_start_on' => '2027-04-01',
        ...$changes,
    ];
}

/** @return array<string, mixed> */
function sbiAccount(array $changes = []): array
{
    return [
        'bank_name' => 'State Bank of India',
        'branch' => 'T. Nagar',
        'account_no' => '3021 4567 8901',
        'account_no_confirmation' => '302145678901',
        'ifsc' => 'sbin0001234',
        'account_type' => 'current',
        'password' => 'Correct-Horse-42',
        ...$changes,
    ];
}

it('lets the Group Admin add a legal entity, keeps the PAN encrypted, and shows and logs it only masked', function () {
    $lakshmi = $this->signIn(TRUST_HOST, 'lakshmi@srividya.example');

    $added = $lakshmi->post('/api/v1/legal-entities', trustEntity())->assertCreated();
    expect($added->json('data'))->toMatchArray([
        'name' => 'Sri Vidya Educational Trust', 'kind' => 'trust', 'pan' => 'XXXXX1234X', 'tan' => 'CHES12345A',
        'gstin' => '33AAATS1234F1Z0', 'accounting_basis' => 'accrual', 'books_start_on' => '2027-04-01', 'is_active' => true, 'bank_accounts' => [],
    ]);

    $row = DB::connection('owner')->table('legal_entities')->first();
    expect($row->pan)->not->toContain('AAATS1234F')
        ->and(LegalEntity::on('platform')->firstOrFail()->pan)->toBe('AAATS1234F');

    $audit = DB::connection('owner')->table('audit_logs')->where('event', 'school.legal_entity_added')->sole();
    expect(json_decode($audit->new_values, true))->toMatchArray(['pan' => 'XXXXX1234X', 'gstin' => '33AAATS1234F1Z0'])
        ->and($audit->new_values)->not->toContain('AAATS1234F"');

    // A change without the PAN keeps it; only what changed is logged.
    $id = $added->json('data.id');
    $lakshmi->put("/api/v1/legal-entities/{$id}", trustEntity(['pan' => null, 'accounting_basis' => 'cash']))
        ->assertOk()->assertJsonPath('data.pan', 'XXXXX1234X')->assertJsonPath('data.accounting_basis', 'cash');
    $changed = DB::connection('owner')->table('audit_logs')->where('event', 'school.legal_entity_updated')->sole();
    expect(json_decode($changed->old_values, true))->toBe(['accounting_basis' => 'accrual'])
        ->and(json_decode($changed->new_values, true))->toBe(['accounting_basis' => 'cash']);
});

it('checks the PAN, TAN and GSTIN, takes the PAN from the GSTIN, and refuses a second entity with the same name', function () {
    $lakshmi = $this->signIn(TRUST_HOST, 'lakshmi@srividya.example');

    $lakshmi->post('/api/v1/legal-entities', trustEntity(['pan' => 'AAAT1234F', 'tan' => 'CHE12345A']))
        ->assertStatus(422)->assertJsonValidationErrors(['pan' => __('school_setup.pan_invalid'), 'tan' => __('school_setup.tan_invalid')]);
    // One character changed: the check character no longer fits.
    $lakshmi->post('/api/v1/legal-entities', trustEntity(['gstin' => '33AAATS1234F1Z5']))
        ->assertStatus(422)->assertJsonValidationErrors(['gstin' => __('school_setup.gstin_invalid')]);
    $lakshmi->post('/api/v1/legal-entities', trustEntity(['gstin' => '99AAATS1234F1ZI']))
        ->assertStatus(422)->assertJsonValidationErrors(['gstin' => __('school_setup.gstin_state_unknown')]);
    $lakshmi->post('/api/v1/legal-entities', trustEntity(['gstin' => '33AAJCS5678K1ZR']))
        ->assertStatus(422)->assertJsonValidationErrors(['gstin' => __('school_setup.gstin_pan_mismatch')]);

    // No PAN typed: the GSTIN carries it.
    $lakshmi->post('/api/v1/legal-entities', trustEntity(['pan' => null]))->assertCreated()->assertJsonPath('data.pan', 'XXXXX1234X');
    $lakshmi->post('/api/v1/legal-entities', trustEntity(['name' => 'SRI VIDYA educational trust', 'gstin' => null, 'pan' => null]))
        ->assertStatus(422)->assertJsonValidationErrors(['name' => __('school_setup.entity_name_taken')]);
    $lakshmi->post('/api/v1/legal-entities', ['name' => 'Sri Vidya Transport Services Private Limited', 'kind' => 'company', 'gstin' => '33AAATS1234F1Z0'])
        ->assertStatus(422)->assertJsonValidationErrors(['gstin' => __('school_setup.entity_gstin_taken')]);

    expect(IndianIds::isGstin('27AAPFU0939F1ZV'))->toBeTrue();
});

it('adds a bank account only with the password, keeps the number encrypted, and shows and logs only its last four digits', function () {
    $lakshmi = $this->signIn(TRUST_HOST, 'lakshmi@srividya.example');
    $entity = $lakshmi->post('/api/v1/legal-entities', trustEntity())->json('data.id');
    $url = "/api/v1/legal-entities/{$entity}/bank-accounts";

    $lakshmi->post($url, sbiAccount(['password' => 'wrong-password']))->assertStatus(422)->assertJsonValidationErrors(['password' => __('auth.password_wrong')]);
    $lakshmi->post($url, sbiAccount(['account_no_confirmation' => '302145678910']))->assertStatus(422)->assertJsonValidationErrors(['account_no' => __('school_setup.account_no_mismatch')]);
    $lakshmi->post($url, sbiAccount(['ifsc' => 'SBIN1001234']))->assertStatus(422)->assertJsonValidationErrors(['ifsc' => __('school_setup.ifsc_invalid')]);

    $added = $lakshmi->post($url, sbiAccount())->assertCreated();
    expect($added->json('data'))->toMatchArray(['bank_name' => 'State Bank of India', 'branch' => 'T. Nagar', 'account_no' => 'XXXX8901', 'ifsc' => 'SBIN0001234', 'account_type' => 'current', 'is_active' => true]);

    $row = DB::connection('owner')->table('bank_accounts')->first();
    expect($row->account_no)->not->toContain('302145678901')->and($row->account_no_last4)->toBe('8901');
    expect(DB::connection('owner')->table('audit_logs')->where('event', 'like', 'school.bank_account%')->get()->pluck('new_values')->implode(' '))
        ->toContain('XXXX8901')->not->toContain('302145678901');

    // The same account cannot be added again, even to another entity.
    $other = $lakshmi->post('/api/v1/legal-entities', ['name' => 'Sri Vidya Transport Services Private Limited', 'kind' => 'company'])->json('data.id');
    $lakshmi->post("/api/v1/legal-entities/{$other}/bank-accounts", sbiAccount())->assertStatus(422)->assertJsonValidationErrors(['account_no' => __('school_setup.account_no_taken')]);

    // A change without the number keeps it; the list shows it under its entity.
    $account = $added->json('data.id');
    $lakshmi->put("/api/v1/bank-accounts/{$account}", sbiAccount(['account_no' => null, 'account_no_confirmation' => null, 'branch' => 'Pondy Bazaar', 'is_active' => false]))
        ->assertOk()->assertJsonPath('data.account_no', 'XXXX8901')->assertJsonPath('data.is_active', false);
    $list = $lakshmi->get('/api/v1/legal-entities')->assertOk();
    expect($list->json('data.0.bank_accounts.0'))->toMatchArray(['branch' => 'Pondy Bazaar', 'account_no' => 'XXXX8901']);

    // An inactive entity takes no new account.
    $lakshmi->put("/api/v1/legal-entities/{$other}", ['name' => 'Sri Vidya Transport Services Private Limited', 'kind' => 'company', 'is_active' => false])->assertOk();
    $lakshmi->post("/api/v1/legal-entities/{$other}/bank-accounts", sbiAccount(['account_no' => '10293847561', 'account_no_confirmation' => '10293847561']))
        ->assertStatus(422)->assertJsonValidationErrors(['legal_entity' => __('school_setup.entity_inactive')]);
});

it('shares the entities with every school of the organization, lets the Chairman only look, and keeps them from school roles and other organizations', function () {
    $this->signIn(TRUST_HOST, 'lakshmi@srividya.example')->post('/api/v1/legal-entities', trustEntity())->assertCreated();

    // The Group Admin at a campus's address sees the same entity.
    $this->signIn(self::HOST_MADURAI, 'lakshmi@srividya.example')->get('/api/v1/legal-entities')->assertOk()->assertJsonCount(1, 'data');

    $chairman = $this->makeUser('Venkataraman Iyer', email: 'venkat@srividya.example');
    $this->grant($chairman, MemberType::Organization, organization: $this->trustA);
    $this->giveRoles($chairman, $this->trustA, ['chairman']);
    $venkat = $this->signIn(TRUST_HOST, 'venkat@srividya.example');
    $venkat->get('/api/v1/legal-entities')->assertOk()->assertJsonPath('data.0.pan', 'XXXXX1234X');
    $venkat->post('/api/v1/legal-entities', trustEntity(['name' => 'Another trust']))->assertForbidden();

    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')->get('/api/v1/legal-entities')->assertForbidden();

    expect($this->inSchool($this->coimbatore, fn () => LegalEntity::query()->count()))->toBe(0);
});

it('keeps bank accounts out of support sessions, and never deletes an entity or account', function () {
    expect(app(PermissionRegistry::class)->blockedWhileImpersonating())->toContain('school.bank_account.manage');

    $this->signIn(TRUST_HOST, 'lakshmi@srividya.example')->post('/api/v1/legal-entities', trustEntity())->assertCreated();

    expect(fn () => $this->inSchool($this->chennai, fn () => LegalEntity::query()->delete()))->toThrow(QueryException::class);
    // A number series names only an entity of its own organization.
    expect(fn () => DB::connection('owner')->table('number_sequences')->insert([
        'ulid' => strtolower((string) str()->ulid()), 'organization_id' => $this->trustB->id, 'school_id' => $this->coimbatore->id,
        'key' => 'fees.receipt', 'legal_entity_id' => LegalEntity::on('platform')->value('id'),
        'prefix' => 'R/', 'suffix' => '', 'padding' => 5, 'reset_rule' => 'yearly',
    ]))->toThrow(QueryException::class);
});

it('shows on the console checklist whether a legal entity is ready for fees', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    $url = "/api/v1/platform/schools/{$this->chennai->ulid}/implementation";

    expect($meena->get($url)->assertOk()->json('data.checks'))->toBe([['key' => 'legal_entity_ready', 'passes' => false]]);

    $lakshmi = $this->signIn(TRUST_HOST, 'lakshmi@srividya.example');
    $entity = $lakshmi->post('/api/v1/legal-entities', trustEntity(['accounting_basis' => null]))->json('data.id');
    $lakshmi->post("/api/v1/legal-entities/{$entity}/bank-accounts", sbiAccount())->assertCreated();
    // No accounting basis yet: not ready.
    expect($meena->get($url)->json('data.checks.0.passes'))->toBeFalse();

    $lakshmi->put("/api/v1/legal-entities/{$entity}", trustEntity(['pan' => null]))->assertOk();
    expect($meena->get($url)->json('data.checks.0.passes'))->toBeTrue()
        // Another organization's school is not helped by it.
        ->and($meena->get("/api/v1/platform/schools/{$this->coimbatore->ulid}/implementation")->json('data.checks.0.passes'))->toBeFalse();
});
