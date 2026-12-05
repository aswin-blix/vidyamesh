<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Only the owner role runs migrations (decision 34), so the application and
 * platform roles have no reason to read or change the migration record.
 */
return new class extends Migration
{
    public function up(): void
    {
        $roles = implode(', ', [(string) config('tenancy.roles.app'), (string) config('tenancy.roles.platform')]);

        DB::statement("REVOKE ALL ON migrations FROM {$roles}");
    }

    public function down(): void
    {
        $roles = implode(', ', [(string) config('tenancy.roles.app'), (string) config('tenancy.roles.platform')]);

        DB::statement("GRANT SELECT, INSERT, UPDATE, DELETE ON migrations TO {$roles}");
    }
};
