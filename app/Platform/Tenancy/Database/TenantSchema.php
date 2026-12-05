<?php

namespace App\Platform\Tenancy\Database;

use App\Platform\Tenancy\Enums\TableKind;
use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The only way tables are created.
 *
 * tenantTable()   a tenant-owned table: tenant columns, keys, indexes, and a forced
 *                 row-level security policy. Nobody can forget a step.
 * platformTable() a table that belongs to no tenant: the application role may read
 *                 it but not write it.
 *
 * A test reads the PostgreSQL catalog and fails if any table with an
 * organization_id column has no forced policy.
 */
final class TenantSchema
{
    public const POLICY_NAME = 'tenant_isolation';

    private const ORGANIZATION_RULE = 'organization_id = (SELECT app_org())';

    private const SCHOOL_RULE = 'organization_id = (SELECT app_org()) '
        ."AND (school_id = (SELECT app_school()) OR (SELECT app_scope()) = 'organization')";

    private const ORGANIZATION_OR_SCHOOL_RULE = 'organization_id = (SELECT app_org()) '
        ."AND (school_id IS NULL OR school_id = (SELECT app_school()) OR (SELECT app_scope()) = 'organization')";

    /**
     * Create a tenant-owned table. The callback adds the table's own columns;
     * id, ulid, organization_id and (for school tables) school_id are added first.
     *
     * @param  Closure(Blueprint): void  $columns
     */
    public static function tenantTable(string $table, Closure $columns, TableKind $kind = TableKind::School): void
    {
        Schema::create($table, function (Blueprint $blueprint) use ($columns, $kind): void {
            $blueprint->id();
            $blueprint->ulid('ulid')->unique();
            $blueprint->foreignId('organization_id')->constrained('organizations');

            if ($kind === TableKind::School) {
                $blueprint->unsignedBigInteger('school_id');
                // Composite key: the database refuses a row whose school belongs to a
                // different organization. Row-level security alone would allow that
                // pair in organization scope.
                $blueprint->foreign(['organization_id', 'school_id'])
                    ->references(['organization_id', 'id'])->on('schools');
                // Leading school_id index, and the target for composite foreign keys
                // such as (school_id, student_id) → (school_id, id).
                $blueprint->unique(['school_id', 'id']);
                $blueprint->index(['organization_id', 'school_id']);
            } elseif ($kind === TableKind::OrganizationOrSchool) {
                $blueprint->unsignedBigInteger('school_id')->nullable();
                $blueprint->foreign(['organization_id', 'school_id'])
                    ->references(['organization_id', 'id'])->on('schools');
                $blueprint->unique(['organization_id', 'id']);
                $blueprint->index(['organization_id', 'school_id']);
            } else {
                $blueprint->unique(['organization_id', 'id']);
            }

            $columns($blueprint);
        });

        self::enforceIsolation($table, match ($kind) {
            TableKind::School => self::SCHOOL_RULE,
            TableKind::OrganizationOrSchool => self::ORGANIZATION_OR_SCHOOL_RULE,
            TableKind::Organization => self::ORGANIZATION_RULE,
        });
    }

    /**
     * Create a platform table.
     *
     * @param  Closure(Blueprint): void  $columns
     */
    public static function platformTable(string $table, Closure $columns): void
    {
        Schema::create($table, $columns);

        $app = self::role('app');
        DB::statement("REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON {$table} FROM {$app}");
    }

    /**
     * Turn on forced row-level security with one rule used for both reading and writing.
     * Used directly only by the two tables that are their own boundary: organizations and schools.
     */
    public static function enforceIsolation(string $table, string $rule): void
    {
        $policy = self::POLICY_NAME;

        DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
        // FORCE makes the policy apply to the table's owner too.
        DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
        DB::statement("CREATE POLICY {$policy} ON {$table} USING ({$rule}) WITH CHECK ({$rule})");
    }

    /**
     * The standard school policy, for a school table that tenantTable() cannot create:
     * a partitioned one, which needs its partition column in the primary key.
     */
    public static function isolateBySchool(string $table): void
    {
        self::enforceIsolation($table, self::SCHOOL_RULE);
    }

    /**
     * Create a table the application role cannot touch at all: devices, tokens,
     * login events. Only the platform role reads and writes it.
     *
     * @param  Closure(Blueprint): void  $columns
     */
    public static function privateTable(string $table, Closure $columns): void
    {
        Schema::create($table, $columns);
        self::makePrivate($table);
    }

    public static function makePrivate(string $table): void
    {
        $app = self::role('app');
        DB::statement("REVOKE ALL ON {$table} FROM {$app}");
    }

    /**
     * Create a table partitioned by month on a timestamp column, with a default
     * partition as a safety net and partitions for this month and the next two.
     * `partitions:ensure` (scheduled monthly) keeps creating them ahead of time.
     *
     * The primary key must include the partition column; $columnsSql is the
     * column and constraint list, written as SQL.
     */
    public static function partitionedByMonth(string $table, string $partitionColumn, string $columnsSql): void
    {
        DB::statement("CREATE TABLE {$table} ({$columnsSql}) PARTITION BY RANGE ({$partitionColumn})");
        DB::statement("CREATE TABLE {$table}_default PARTITION OF {$table} DEFAULT");
        Partitions::closeDirectAccess("{$table}_default");

        Partitions::ensureMonthly($table, now()->utc(), 2);
    }

    /** Make a table append-only for the application role (audit logs, journal lines). */
    public static function appendOnly(string $table): void
    {
        $app = self::role('app');
        DB::statement("REVOKE UPDATE, DELETE, TRUNCATE ON {$table} FROM {$app}");
    }

    /**
     * A tenant table the application role may only read: subscriptions and feature overrides,
     * which only the Super Admin console (platform role) changes.
     */
    public static function readOnlyForApplication(string $table): void
    {
        $app = self::role('app');
        DB::statement("REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON {$table} FROM {$app}");
    }

    private static function role(string $name): string
    {
        $role = (string) config("tenancy.roles.{$name}");

        if (preg_match('/^[a-z_][a-z0-9_]*$/', $role) !== 1) {
            throw new \InvalidArgumentException("Invalid database role name for [{$name}].");
        }

        return $role;
    }
}
