<?php

/*
| Reads the PostgreSQL catalog. These tests fail the build if anyone adds a
| tenant table without forced row-level security, however it was created.
*/

use App\Platform\Identity\Models\User;
use Illuminate\Support\Facades\DB;

// Platform tables that carry organization_id without being tenant-owned.
// Adding a table here needs an entry in docs/DECISIONS.md.
const PLATFORM_TABLES_WITH_ORGANIZATION = ['domains', 'access_scopes'];

// Global identity tables only the platform role may use (docs/DECISIONS.md, decision 37).
const PRIVATE_TABLES = ['user_devices', 'personal_access_tokens', 'login_events', 'signups', 'signup_documents'];

function appRoleCanTouch(string $table): bool
{
    $row = DB::connection('owner')->selectOne(
        "select has_table_privilege('vidyamesh_app', ?, 'SELECT') or has_table_privilege('vidyamesh_app', ?, 'INSERT') "
        ."or has_table_privilege('vidyamesh_app', ?, 'UPDATE') or has_table_privilege('vidyamesh_app', ?, 'DELETE') "
        ."or exists (select 1 from information_schema.column_privileges where grantee = 'vidyamesh_app' and table_name = ?) as can",
        [$table, $table, $table, $table, $table],
    );

    return (bool) $row->can;
}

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

        // A table the application role cannot touch at all needs no policy (login_events and its partitions).
        if (! appRoleCanTouch($table->name)) {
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

it('forces row-level security on every table the application role can write, with a short list of exceptions', function () {
    // The framework's queue tables hold no tenant data in their own columns: job payloads carry
    // the context (decision 33). Adding a table here needs an entry in docs/DECISIONS.md.
    $exceptions = ['jobs', 'job_batches', 'failed_jobs'];

    $tables = DB::connection('owner')->select(<<<'SQL'
        select c.relname as name, c.relrowsecurity as enabled, c.relforcerowsecurity as forced
        from pg_class c
        join pg_namespace n on n.oid = c.relnamespace and n.nspname = 'public'
        where c.relkind in ('r', 'p') and not c.relispartition
          and (has_table_privilege('vidyamesh_app', c.oid, 'INSERT')
            or has_table_privilege('vidyamesh_app', c.oid, 'UPDATE')
            or has_table_privilege('vidyamesh_app', c.oid, 'DELETE'))
    SQL);

    $checked = [];

    foreach ($tables as $table) {
        if (in_array($table->name, $exceptions, true)) {
            continue;
        }

        expect($table->enabled && $table->forced)->toBeTrue("{$table->name}: the application role can write it, but row-level security is not forced");
        $checked[] = $table->name;
    }

    expect($checked)->toContain('roles', 'role_permissions', 'role_assignments', 'memberships');
    expect(appRoleCanTouch('migrations'))->toBeFalse();
});

it('covers every command the application role may run with a policy that checks reads and writes', function () {
    $tables = collect(DB::connection('owner')->select(
        "select tablename, cmd, qual, with_check from pg_policies where schemaname = 'public'"
    ))->groupBy('tablename');

    expect($tables)->not->toBeEmpty();

    foreach ($tables as $table => $policies) {
        $commands = $policies->pluck('cmd')->all();

        foreach (['SELECT', 'INSERT', 'UPDATE', 'DELETE'] as $command) {
            $granted = DB::connection('owner')->selectOne(
                'select has_table_privilege(?, ?, ?) as ok', ['vidyamesh_app', $table, $command]
            )->ok;

            if ($granted) {
                expect(in_array('ALL', $commands, true) || in_array($command, $commands, true))
                    ->toBeTrue("{$table}: the application role may {$command} but no policy covers it");
            }
        }

        foreach ($policies as $policy) {
            if (in_array($policy->cmd, ['ALL', 'SELECT', 'UPDATE', 'DELETE'], true)) {
                expect($policy->qual)->not->toBeNull("{$table}: a {$policy->cmd} policy has no USING rule");
            }
            if (in_array($policy->cmd, ['ALL', 'INSERT', 'UPDATE'], true)) {
                expect($policy->with_check)->not->toBeNull("{$table}: a {$policy->cmd} policy has no WITH CHECK rule");
            }
        }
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

it('keeps the private identity tables, and every partition, closed to the application role', function () {
    $partitions = collect(DB::connection('owner')->select(
        "select c.relname from pg_class c where c.relispartition and c.relnamespace = 'public'::regnamespace"
    ))->pluck('relname')->all();

    expect($partitions)->toContain('login_events_default');

    foreach ([...PRIVATE_TABLES, ...$partitions] as $table) {
        expect(appRoleCanTouch($table))->toBeFalse("{$table}: the application role has access");
    }

    foreach ($partitions as $partition) {
        $platform = DB::connection('owner')->selectOne(
            "select has_table_privilege('vidyamesh_platform', ?, 'SELECT') as can", [$partition]
        );
        expect($platform->can)->toBeFalse("{$partition}: reachable directly, not only through its parent table");
    }
});

it('lets the application role read only the public columns of users, and write none', function () {
    $columns = collect(DB::connection('owner')->select(
        "select column_name from information_schema.column_privileges where grantee = 'vidyamesh_app' and table_name = 'users' and privilege_type = 'SELECT'"
    ))->pluck('column_name')->sort()->values()->all();

    expect($columns)->toBe(collect(User::PUBLIC_COLUMNS)->sort()->values()->all());

    foreach (['INSERT', 'UPDATE', 'DELETE'] as $command) {
        $row = DB::connection('owner')->selectOne("select has_table_privilege('vidyamesh_app', 'users', ?) as can", [$command]);
        expect($row->can)->toBeFalse("users: the application role can {$command}");
    }
});

it('never lets anyone change or remove a login event', function () {
    foreach (['vidyamesh_app', 'vidyamesh_platform'] as $role) {
        foreach (['UPDATE', 'DELETE', 'TRUNCATE'] as $command) {
            $row = DB::connection('owner')->selectOne('select has_table_privilege(?, ?, ?) as can', [$role, 'login_events', $command]);
            expect($row->can)->toBeFalse("{$role} can {$command} login_events");
        }
    }
});

it('lets the application role read subscriptions, feature overrides, the go-live checklist and support sessions but never change them (decisions 73, 75, 76)', function () {
    foreach (['subscriptions', 'feature_overrides', 'plans', 'plan_features', 'features', 'implementation_items', 'impersonations'] as $table) {
        $rights = DB::connection('owner')->selectOne(
            "select has_table_privilege('vidyamesh_app', ?, 'SELECT') as can_read, "
            ."has_table_privilege('vidyamesh_app', ?, 'INSERT') or has_table_privilege('vidyamesh_app', ?, 'UPDATE') "
            ."or has_table_privilege('vidyamesh_app', ?, 'DELETE') as can_write",
            [$table, $table, $table, $table],
        );

        expect($rights->can_read)->toBeTrue("{$table}: the application role cannot read it");
        expect($rights->can_write)->toBeFalse("{$table}: the application role can change it");
    }
});
