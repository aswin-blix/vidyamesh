<?php

namespace Tests;

use App\Platform\Console\Actions\SyncAccessCatalog;
use App\Platform\Identity\Contracts\IdentityNotifier;
use App\Platform\Tenancy\Database\TenantSchema;
use App\Platform\Tenancy\Enums\TableKind;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\Browser;
use Tests\Support\FakeIdentityNotifier;
use Tests\Support\IdentityFixtures;
use Tests\Support\Modules\UseProbeModules;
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
    use IdentityFixtures;
    use TenancyHelpers;
    use UseProbeModules;

    private static bool $schemaReady = false;

    public FakeIdentityNotifier $notifier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->notifier = new FakeIdentityNotifier;
        $this->app->instance(IdentityNotifier::class, $this->notifier);

        if (! self::$schemaReady) {
            Artisan::call('migrate:fresh', ['--force' => true, '--database' => 'owner']);
            $this->createProbeTables();
            self::$schemaReady = true;
        }

        $this->emptyTables();
    }

    /** Clears cookies, headers, and server variables a previous request set on the test client. */
    public function resetClient(): void
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->defaultHeaders = [];
        $this->serverVariables = [];
        $this->withCredentials = false;
    }

    protected function browser(string $host, string $ip = '127.0.0.1'): Browser
    {
        return new Browser($this, $host, $ip);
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
            $table->jsonb('custom_fields')->nullable();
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

        // Master lists that migrations fill (states) stay, as they do on every server.
        $tables = collect($owner->select("select tablename from pg_tables where schemaname = 'public' and tablename not in ('migrations', 'states')"))
            ->pluck('tablename')
            ->implode(', ');

        $owner->statement("TRUNCATE {$tables} RESTART IDENTITY CASCADE");
        $owner->statement("INSERT INTO access_scopes (level, created_at, updated_at) VALUES ('platform', now(), now())");

        // The permission catalogue and the platform's default roles, as `access:sync` leaves them after a deploy.
        app(SyncAccessCatalog::class)->handle();
    }
}
