<?php

namespace Tests;

use App\Platform\Tenancy\Database\TenantSchema;
use App\Platform\Tenancy\Enums\TableKind;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenancyHelpers;

/**
 * Tests run on PostgreSQL with the real database roles, never as a superuser,
 * because a superuser bypasses row-level security and would hide mistakes.
 *
 * The schema is built once per test run. Tables are emptied before each test
 * (docs/DECISIONS.md, decision 35).
 */
abstract class TestCase extends BaseTestCase
{
    use TenancyHelpers;

    private static bool $schemaReady = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (! self::$schemaReady) {
            Artisan::call('migrate:fresh', ['--force' => true, '--database' => 'owner']);
            $this->createProbeTables();
            self::$schemaReady = true;
        }

        $this->emptyTables();
    }

    protected function tearDown(): void
    {
        foreach (['tenant', 'platform', 'owner'] as $connection) {
            DB::disconnect($connection);
        }

        parent::tearDown();
    }

    /**
     * Two tables that exist only in the test database, created through the real
     * tenantTable() helper. The isolation tests use them to prove the helper's
     * guarantees for any table it creates.
     */
    private function createProbeTables(): void
    {
        config(['database.default' => 'owner']);

        TenantSchema::tenantTable('probe_notes', function (Blueprint $table) {
            $table->string('body');
            $table->timestampsTz();
        });

        TenantSchema::tenantTable('probe_contacts', function (Blueprint $table) {
            $table->string('name');
            $table->timestampsTz();
        }, TableKind::Organization);

        config(['database.default' => 'tenant']);
        DB::disconnect('owner');
    }

    private function emptyTables(): void
    {
        $owner = DB::connection('owner');

        $tables = collect($owner->select("select tablename from pg_tables where schemaname = 'public' and tablename <> 'migrations'"))
            ->pluck('tablename')
            ->implode(', ');

        $owner->statement("TRUNCATE {$tables} RESTART IDENTITY CASCADE");
        $owner->statement("INSERT INTO access_scopes (level, created_at, updated_at) VALUES ('platform', now(), now())");
    }
}
