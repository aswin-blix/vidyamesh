<?php

/*
| Layer two: the database itself. These tests go around the application's own
| scopes with plain SQL, as the application role, to prove that row-level
| security holds even if application code gets something wrong.
*/

use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProbeContact;
use Tests\Support\ProbeNote;

beforeEach(function () {
    $this->trustA = $this->makeOrganization('sri-vidya-trust');
    $this->schoolA1 = $this->makeSchool($this->trustA, 'sri-vidya-chennai');
    $this->schoolA2 = $this->makeSchool($this->trustA, 'sri-vidya-madurai');

    $this->trustB = $this->makeOrganization('bharathi-society', 'Bharathi Educational Society');
    $this->schoolB1 = $this->makeSchool($this->trustB, 'bharathi-coimbatore', 'Bharathi Vidyalaya');

    $this->inSchool($this->schoolA1, fn () => ProbeNote::create(['body' => 'A1 note']));
    $this->inSchool($this->schoolA2, fn () => ProbeNote::create(['body' => 'A2 note']));
    $this->inSchool($this->schoolB1, fn () => ProbeNote::create(['body' => 'B1 note']));
    $this->inOrganization($this->trustA, fn () => ProbeContact::create(['name' => 'A contact']));
    $this->inOrganization($this->trustB, fn () => ProbeContact::create(['name' => 'B contact']));
});

$sql = fn (string $query, array $bindings = []) => DB::connection('tenant')->select($query, $bindings);

it('shows no rows on any tenant table when no tenant context is set', function () use ($sql) {
    foreach (['probe_notes', 'probe_contacts', 'organizations', 'schools'] as $table) {
        expect($sql("select * from {$table}"))->toBeEmpty("{$table} leaked rows with no context");
    }
});

it('refuses every write when no tenant context is set', function () {
    $insert = fn () => DB::connection('tenant')->insert(
        'insert into probe_notes (ulid, organization_id, school_id, body) values (?, ?, ?, ?)',
        [(string) Str::ulid(), $this->trustA->id, $this->schoolA1->id, 'forged'],
    );

    expect($insert)->toThrow(QueryException::class, 'row-level security');
    expect(DB::connection('tenant')->update("update probe_notes set body = 'hacked'"))->toBe(0);
    expect(DB::connection('tenant')->delete('delete from probe_notes'))->toBe(0);
    expect(DB::connection('platform')->table('probe_notes')->where('body', 'hacked')->count())->toBe(0);
    expect(DB::connection('platform')->table('probe_notes')->count())->toBe(3);
});

it('shows a school only its own rows, even to plain SQL that asks for another school by ID', function () use ($sql) {
    $this->inSchool($this->schoolB1, function () use ($sql) {
        expect(array_column($sql('select body from probe_notes'), 'body'))->toBe(['B1 note']);

        // Asking for another tenant's rows by ID returns nothing.
        expect($sql('select * from probe_notes where school_id = ?', [$this->schoolA1->id]))->toBeEmpty();
        expect($sql('select * from probe_notes where organization_id = ?', [$this->trustA->id]))->toBeEmpty();
        expect($sql('select * from probe_contacts where organization_id = ?', [$this->trustA->id]))->toBeEmpty();
        expect($sql('select * from schools where id = ?', [$this->schoolA1->id]))->toBeEmpty();
        expect($sql('select * from organizations where id = ?', [$this->trustA->id]))->toBeEmpty();
    });
});

it('separates two schools of the same organization', function () use ($sql) {
    $this->inSchool($this->schoolA1, function () use ($sql) {
        expect(array_column($sql('select body from probe_notes'), 'body'))->toBe(['A1 note']);
        expect($sql('select * from probe_notes where school_id = ?', [$this->schoolA2->id]))->toBeEmpty();
        expect(array_column($sql('select slug from schools'), 'slug'))->toBe(['sri-vidya-chennai']);

        // Organization-scoped data is shared by the organization's schools.
        expect(array_column($sql('select name from probe_contacts'), 'name'))->toBe(['A contact']);
    });
});

it('lets organization scope see all of its own schools and nothing of another organization', function () use ($sql) {
    $this->inOrganization($this->trustA, function () use ($sql) {
        expect(array_column($sql('select body from probe_notes order by id'), 'body'))->toBe(['A1 note', 'A2 note']);
        expect(array_column($sql('select slug from schools order by id'), 'slug'))->toBe(['sri-vidya-chennai', 'sri-vidya-madurai']);
        expect($sql('select * from probe_notes where organization_id = ?', [$this->trustB->id]))->toBeEmpty();
        expect($sql('select * from organizations'))->toHaveCount(1);
    });
});

it('refuses to write a row into another school or organization', function () {
    $this->inSchool($this->schoolB1, function () {
        $forge = fn (int $organizationId, int $schoolId) => fn () => DB::connection('tenant')->insert(
            'insert into probe_notes (ulid, organization_id, school_id, body) values (?, ?, ?, ?)',
            [(string) Str::ulid(), $organizationId, $schoolId, 'forged'],
        );

        expect($forge($this->trustA->id, $this->schoolA1->id))->toThrow(QueryException::class, 'row-level security');
        // Own organization, somebody else's school.
        expect($forge($this->trustB->id, $this->schoolA1->id))->toThrow(QueryException::class, 'row-level security');
    });

    $this->inSchool($this->schoolA1, function () {
        // Same organization, the other campus.
        $forge = fn () => DB::connection('tenant')->insert(
            'insert into probe_notes (ulid, organization_id, school_id, body) values (?, ?, ?, ?)',
            [(string) Str::ulid(), $this->trustA->id, $this->schoolA2->id, 'forged'],
        );

        expect($forge)->toThrow(QueryException::class, 'row-level security');
    });
});

it('refuses to move a row to another school, and cannot touch rows it cannot see', function () {
    $this->inSchool($this->schoolA1, function () {
        $move = fn () => DB::connection('tenant')->update('update probe_notes set school_id = ?', [$this->schoolA2->id]);
        expect($move)->toThrow(QueryException::class, 'row-level security');

        $moveOrganization = fn () => DB::connection('tenant')->update(
            'update probe_notes set organization_id = ?, school_id = ?', [$this->trustB->id, $this->schoolB1->id],
        );
        expect($moveOrganization)->toThrow(QueryException::class, 'row-level security');
    });

    $this->inSchool($this->schoolB1, function () {
        expect(DB::connection('tenant')->update("update probe_notes set body = 'hacked' where school_id = ?", [$this->schoolA1->id]))->toBe(0);
        expect(DB::connection('tenant')->delete('delete from probe_notes where school_id = ?', [$this->schoolA1->id]))->toBe(0);
        expect(DB::connection('tenant')->update("update schools set name = 'hacked' where id = ?", [$this->schoolA1->id]))->toBe(0);
    });

    expect(DB::connection('platform')->table('probe_notes')->orderBy('id')->pluck('body')->all())
        ->toBe(['A1 note', 'A2 note', 'B1 note']);
});

it('does not let platform scope reach tenant rows through the tenant connection', function () use ($sql) {
    app(Tenancy::class)->run(TenantContext::platform(), function () use ($sql) {
        expect($sql('select * from probe_notes'))->toBeEmpty();
        expect($sql('select * from organizations'))->toBeEmpty();
    });
});

it('cannot be switched off by the application role', function () {
    $tenant = DB::connection('tenant');

    expect(fn () => $tenant->statement('ALTER TABLE probe_notes DISABLE ROW LEVEL SECURITY'))->toThrow(QueryException::class);
    expect(fn () => $tenant->statement('DROP POLICY tenant_isolation ON probe_notes'))->toThrow(QueryException::class);
    expect(fn () => $tenant->statement('SET ROLE vidyamesh_platform'))->toThrow(QueryException::class);
    expect(fn () => $tenant->statement('SET ROLE vidyamesh_owner'))->toThrow(QueryException::class);
    expect(fn () => $tenant->statement('CREATE TABLE sneaky (id int)'))->toThrow(QueryException::class);
});
