<?php

/*
| Reads the PostgreSQL catalog. These tests fail the build if anyone adds a
| tenant table without forced row-level security, however it was created.
*/

use Illuminate\Support\Facades\DB;

// Platform tables that carry organization_id without being tenant-owned.
// Adding a table here needs an entry in docs/DECISIONS.md.
const PLATFORM_TABLES_WITH_ORGANIZATION = ['domains', 'access_scopes'];

it('forces row-level security with a policy on every table that has an organization_id column', function () {
    $tables = DB::connection('owner')->select(<<<'SQL'
        select c.relname as name, c.relrowsecurity as enabled, c.relforcerowsecurity as forced,
               (select count(*) from pg_policy p where p.polrelid = c.oid) as policies
        from pg_class c
        join pg_namespace n on n.oid = c.relnamespace and n.nspname = 'public'
        where c.relkind in ('r', 'p')
          and (c.relname = 'organizations' or exists (
                select 1 from pg_attribute a
                where a.attrelid = c.oid and a.attname = 'organization_id' and not a.attisdropped))
    SQL);

    $checked = 0;

    foreach ($tables as $table) {
        if (in_array($table->name, PLATFORM_TABLES_WITH_ORGANIZATION, true)) {
            continue;
        }

        expect($table->enabled)->toBeTrue("{$table->name}: row-level security is not enabled");
        expect($table->forced)->toBeTrue("{$table->name}: row-level security is not forced");
        expect($table->policies)->toBeGreaterThan(0, "{$table->name}: no policy");
        $checked++;
    }

    // organizations, schools, and the two probe tables at least.
    expect($checked)->toBeGreaterThanOrEqual(4);
});

it('makes every policy cover both reading and writing', function () {
    $policies = DB::connection('owner')->select(
        "select tablename, cmd, qual, with_check from pg_policies where schemaname = 'public'"
    );

    expect($policies)->not->toBeEmpty();

    foreach ($policies as $policy) {
        expect($policy->cmd)->toBe('ALL', "{$policy->tablename}: the policy does not cover every command");
        expect($policy->qual)->not->toBeNull("{$policy->tablename}: no USING rule");
        expect($policy->with_check)->not->toBeNull("{$policy->tablename}: no WITH CHECK rule");
    }
});

it('gives the application role no way around row-level security', function () {
    $role = DB::connection('owner')->selectOne(
        "select rolsuper, rolbypassrls, rolcreaterole, rolcreatedb from pg_roles where rolname = 'vidyamesh_app'"
    );

    expect($role->rolsuper)->toBeFalse();
    expect($role->rolbypassrls)->toBeFalse();
    expect($role->rolcreaterole)->toBeFalse();
    expect($role->rolcreatedb)->toBeFalse();

    $current = DB::connection('tenant')->selectOne('select current_user as name');
    expect($current->name)->toBe('vidyamesh_app');

    $ownsAnything = DB::connection('owner')->selectOne(
        "select count(*) as n from pg_tables where schemaname = 'public' and tableowner = 'vidyamesh_app'"
    );
    expect($ownsAnything->n)->toBe(0);
});

it('lets the application role read platform tables but not write them', function () {
    foreach (PLATFORM_TABLES_WITH_ORGANIZATION as $table) {
        $rights = DB::connection('owner')->selectOne(
            "select has_table_privilege('vidyamesh_app', ?, 'SELECT') as can_read, "
            ."has_table_privilege('vidyamesh_app', ?, 'INSERT') as can_insert, "
            ."has_table_privilege('vidyamesh_app', ?, 'UPDATE') as can_update, "
            ."has_table_privilege('vidyamesh_app', ?, 'DELETE') as can_delete",
            [$table, $table, $table, $table],
        );

        expect($rights->can_read)->toBeTrue();
        expect($rights->can_insert)->toBeFalse("{$table}: the application role can insert");
        expect($rights->can_update)->toBeFalse("{$table}: the application role can update");
        expect($rights->can_delete)->toBeFalse("{$table}: the application role can delete");
    }
});

it('evaluates the tenant functions once per query, not once per row', function () {
    $school = $this->makeSchool($this->makeOrganization('plan-check-trust'), 'plan-check-school');

    $plan = $this->inSchool($school, fn () => collect(DB::connection('tenant')->select('explain select * from probe_notes'))
        ->pluck('QUERY PLAN')->implode("\n"));

    expect($plan)->toContain('InitPlan');
});
