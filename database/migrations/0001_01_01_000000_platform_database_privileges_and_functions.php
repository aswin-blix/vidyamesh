<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rights of the application and platform roles, and the functions the
 * row-level security policies read the tenant context from.
 * The roles themselves are created by infra/docker/postgres/init/02-roles.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        $app = config('tenancy.roles.app');
        $platform = config('tenancy.roles.platform');

        DB::statement("GRANT USAGE ON SCHEMA public TO {$app}, {$platform}");

        // Applies to every table and sequence the owner creates from now on.
        DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO {$app}, {$platform}");
        DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO {$app}, {$platform}");

        // An unset or empty setting gives NULL, and NULL never equals a row's ID:
        // with no tenant context, every policy hides every row and refuses every write.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION app_org() RETURNS bigint LANGUAGE sql STABLE AS
            $$ SELECT NULLIF(current_setting('app.organization_id', true), '')::bigint $$
        SQL);
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION app_school() RETURNS bigint LANGUAGE sql STABLE AS
            $$ SELECT NULLIF(current_setting('app.school_id', true), '')::bigint $$
        SQL);
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION app_user() RETURNS bigint LANGUAGE sql STABLE AS
            $$ SELECT NULLIF(current_setting('app.user_id', true), '')::bigint $$
        SQL);
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION app_scope() RETURNS text LANGUAGE sql STABLE AS
            $$ SELECT NULLIF(current_setting('app.scope', true), '') $$
        SQL);
    }

    public function down(): void
    {
        $app = config('tenancy.roles.app');
        $platform = config('tenancy.roles.platform');

        DB::statement('DROP FUNCTION IF EXISTS app_org(), app_school(), app_user(), app_scope()');
        DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE ALL ON TABLES FROM {$app}, {$platform}");
        DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE ALL ON SEQUENCES FROM {$app}, {$platform}");
        DB::statement("REVOKE USAGE ON SCHEMA public FROM {$app}, {$platform}");
    }
};
