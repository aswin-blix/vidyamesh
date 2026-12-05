<?php

/*
| People are global and memberships span tenants, so they have their own
| row-level security rules. These tests read them through the application
| role, as module code will.
*/

use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Models\Membership;
use App\Platform\Identity\Models\User;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\ProbeNote;

beforeEach(fn () => $this->seedPeople());

$tenantSql = fn (string $query, array $bindings = []) => DB::connection('tenant')->select($query, $bindings);

it('shows no people and no memberships with no tenant context', function () use ($tenantSql) {
    expect($tenantSql('select id from users'))->toBeEmpty();
    expect($tenantSql('select id from memberships'))->toBeEmpty();
});

it('shows a school its own people and its organization\'s admins, and nobody else', function () use ($tenantSql) {
    $this->inSchool($this->chennai, function () use ($tenantSql) {
        $names = collect($tenantSql('select name from users order by name'))->pluck('name')->all();

        expect($names)->toBe(['Lakshmi Narayanan', 'Priya Raghavan', 'Ramesh Kumar']);
        expect($tenantSql('select id from users where id = ?', [$this->arun->id]))->toBeEmpty();
        expect($tenantSql('select id from users where id = ?', [$this->meena->id]))->toBeEmpty();
    });
});

it('never lets the application role read a password or a two-step secret', function () {
    $this->inSchool($this->chennai, function () {
        foreach (['password', 'two_factor_secret', 'two_factor_recovery_codes', 'select *'] as $column) {
            $query = $column === 'select *' ? 'select * from users' : "select {$column} from users";

            expect(fn () => DB::connection('tenant')->select($query))->toThrow(QueryException::class, 'permission denied');
        }
    });
});

it('loads people through the tenant connection with their public details only', function () {
    $user = $this->inSchool($this->chennai, fn () => User::query()->where('id', $this->priya->id)->first());

    expect($user->name)->toBe('Priya Raghavan');
    expect($user->getAttributes())->not->toHaveKey('password');
    expect($this->inSchool($this->chennai, fn () => User::query()->find($this->arun->id)))->toBeNull();
});

it('cannot create, change, or remove a person through the application role', function () {
    $this->inSchool($this->chennai, function () {
        expect(fn () => DB::connection('tenant')->insert("insert into users (ulid, name, email) values ('01JTESTUSER000000000000000', 'Fake', 'fake@example.com')"))
            ->toThrow(QueryException::class, 'permission denied');
        expect(fn () => DB::connection('tenant')->update("update users set name = 'Hacked' where id = ?", [$this->priya->id]))
            ->toThrow(QueryException::class, 'permission denied');
        expect(fn () => DB::connection('tenant')->delete('delete from users where id = ?', [$this->priya->id]))
            ->toThrow(QueryException::class, 'permission denied');
    });
});

it('shows a school only its own memberships, plus its organization\'s admins', function () use ($tenantSql) {
    $this->inSchool($this->chennai, function () use ($tenantSql) {
        $rows = collect($tenantSql('select school_id, member_type from memberships order by id'));

        expect($rows->pluck('school_id')->filter()->unique()->values()->all())->toBe([$this->chennai->id]);
        expect($rows->whereNull('school_id')->pluck('member_type')->all())->toBe(['organization']);
        expect($tenantSql('select id from memberships where member_type = ?', ['platform']))->toBeEmpty();
        expect($tenantSql('select id from memberships where organization_id = ?', [$this->trustB->id]))->toBeEmpty();
    });

    $this->inOrganization($this->trustA, function () use ($tenantSql) {
        expect(collect($tenantSql('select distinct organization_id from memberships'))->pluck('organization_id')->all())->toBe([$this->trustA->id]);
    });
});

it('shows a person their own memberships in every organization, and only their own', function () use ($tenantSql) {
    $this->grant($this->priya, MemberType::Guardian, school: $this->coimbatore);

    // Signed in at Chennai: Priya's own Coimbatore membership is visible to her, nobody else's is.
    app(Tenancy::class)->run(TenantContext::school($this->trustA->id, $this->chennai->id, userId: $this->priya->id), function () use ($tenantSql) {
        $coimbatore = collect($tenantSql('select user_id from memberships where school_id = ?', [$this->coimbatore->id]))->pluck('user_id')->all();

        expect($coimbatore)->toBe([$this->priya->id]);
    });
});

it('refuses to grant a membership in another tenant through the application role', function () {
    $this->inSchool($this->chennai, function () {
        $scope = DB::connection('platform')->table('access_scopes')->where('school_id', $this->coimbatore->id)->value('id');

        expect(fn () => Membership::query()->create([
            'user_id' => $this->priya->id,
            'organization_id' => $this->trustB->id,
            'school_id' => $this->coimbatore->id,
            'access_scope_id' => $scope,
            'member_type' => 'staff',
        ]))->toThrow(QueryException::class, 'row-level security');
    });
});

it('cannot read devices, tokens, or the sign-in record through the application role', function () {
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $this->inSchool($this->chennai, function () {
        foreach (['user_devices', 'personal_access_tokens', 'login_events'] as $table) {
            expect(fn () => DB::connection('tenant')->select("select * from {$table}"))->toThrow(QueryException::class, 'permission denied');
        }
    });
});

it('looks up a record from the address inside the signed-in school, so another school\'s record is not found', function () {
    Route::middleware(['api', 'tenant', 'auth:sanctum', 'member'])
        ->get('/api/v1/test-notes/{note}', fn (ProbeNote $note) => ['body' => $note->body]);

    $mine = $this->inSchool($this->chennai, fn () => ProbeNote::create(['body' => 'Chennai circular']));
    $theirs = $this->inSchool($this->coimbatore, fn () => ProbeNote::create(['body' => 'Coimbatore circular']));

    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $browser->get('/api/v1/test-notes/'.$mine->ulid)->assertOk()->assertJsonPath('body', 'Chennai circular');
    $browser->get('/api/v1/test-notes/'.$theirs->ulid)->assertNotFound();
});

it('puts the signed-in person into the database session for the length of the request only', function () {
    Route::middleware(['api', 'tenant', 'auth:sanctum', 'member'])
        ->get('/api/v1/test-session-user', fn () => $this->sessionSettings());

    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $browser->get('/api/v1/test-session-user')->assertOk()
        ->assertJsonPath('user_id', (string) $this->priya->id)
        ->assertJsonPath('school_id', (string) $this->chennai->id);

    expect($this->sessionSettings())->toBe(['scope' => '', 'organization_id' => '', 'school_id' => '', 'user_id' => '']);
});
