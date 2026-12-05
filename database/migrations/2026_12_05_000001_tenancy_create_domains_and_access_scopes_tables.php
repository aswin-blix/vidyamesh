<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Platform tables. They carry organization_id but are not tenant-owned: a host
 * must be looked up before any tenant is known, and scope IDs are not secret.
 * The application role can read them and cannot write them.
 */
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::platformTable('domains', function (Blueprint $table) {
            $table->id();
            $table->string('host', 253)->unique();
            $table->foreignId('organization_id')->constrained('organizations');
            // Null for an organization's own host.
            $table->unsignedBigInteger('school_id')->nullable();
            // The school must belong to the same organization.
            $table->foreign(['organization_id', 'school_id'])->references(['organization_id', 'id'])->on('schools');
            $table->string('kind', 20);
            $table->boolean('is_primary')->default(false);
            $table->timestampTz('verified_at')->nullable();
            $table->string('verification_token', 64)->nullable();
            $table->timestampsTz();

            $table->index(['organization_id', 'school_id']);
        });

        DB::statement('ALTER TABLE domains ADD CONSTRAINT domains_host_lowercase CHECK (host = lower(host))');

        TenantSchema::platformTable('access_scopes', function (Blueprint $table) {
            $table->id();
            $table->string('level', 20);
            $table->foreignId('organization_id')->nullable()->constrained('organizations');
            $table->unsignedBigInteger('school_id')->nullable();
            $table->foreign(['organization_id', 'school_id'])->references(['organization_id', 'id'])->on('schools');
            $table->timestampsTz();
        });

        // Exactly one scope per target, and the columns must match the level.
        DB::statement("CREATE UNIQUE INDEX access_scopes_platform_unique ON access_scopes (level) WHERE level = 'platform'");
        DB::statement("CREATE UNIQUE INDEX access_scopes_organization_unique ON access_scopes (organization_id) WHERE level = 'organization'");
        DB::statement("CREATE UNIQUE INDEX access_scopes_school_unique ON access_scopes (school_id) WHERE level = 'school'");
        DB::statement(<<<'SQL'
            ALTER TABLE access_scopes ADD CONSTRAINT access_scopes_level_matches_target CHECK (
                (level = 'platform' AND organization_id IS NULL AND school_id IS NULL)
                OR (level = 'organization' AND organization_id IS NOT NULL AND school_id IS NULL)
                OR (level = 'school' AND organization_id IS NOT NULL AND school_id IS NOT NULL)
            )
        SQL);

        DB::table('access_scopes')->insert(['level' => 'platform', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('access_scopes');
        Schema::dropIfExists('domains');
    }
};
