<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * users is global: one row per person, whatever schools they belong to.
 * memberships say where a person may enter, and as what.
 * Both have their own row-level security rules (docs/architecture/03, section 5.4).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Read-only for the application role; written only by the identity store.
        TenantSchema::platformTable('users', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name');
            // E.164, for example +919876543210.
            $table->string('mobile', 16)->nullable()->unique();
            $table->string('email')->nullable()->unique();
            // Null for people who sign in only with a one-time code.
            $table->string('password')->nullable();
            $table->timestampTz('password_changed_at')->nullable();
            $table->timestampTz('mobile_verified_at')->nullable();
            $table->timestampTz('email_verified_at')->nullable();
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestampTz('two_factor_confirmed_at')->nullable();
            $table->string('locale', 5)->default('en');
            $table->string('status', 20)->default('active');
            $table->timestampTz('last_login_at')->nullable();
            $table->boolean('reverify_required')->default(false);
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE users ADD CONSTRAINT users_has_a_login CHECK (mobile IS NOT NULL OR email IS NOT NULL)');
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_email_lowercase CHECK (email = lower(email))');

        Schema::create('memberships', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained('users');
            // Null only for platform staff.
            $table->foreignId('organization_id')->nullable()->constrained('organizations');
            // Null for an organization-level or platform membership.
            $table->unsignedBigInteger('school_id')->nullable();
            $table->foreign(['organization_id', 'school_id'])->references(['organization_id', 'id'])->on('schools');
            $table->foreignId('access_scope_id')->constrained('access_scopes');
            $table->string('member_type', 20);
            // The staff, guardian, or student row, once those tables exist.
            $table->unsignedBigInteger('member_id')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestampTz('last_used_at')->nullable();
            $table->timestampsTz();

            $table->index(['organization_id', 'school_id']);
        });

        DB::statement('CREATE UNIQUE INDEX memberships_unique ON memberships (user_id, access_scope_id, member_type, member_id) NULLS NOT DISTINCT');
        DB::statement(<<<'SQL'
            ALTER TABLE memberships ADD CONSTRAINT memberships_type_matches_target CHECK (
                (member_type = 'platform' AND organization_id IS NULL AND school_id IS NULL)
                OR (member_type = 'organization' AND organization_id IS NOT NULL AND school_id IS NULL)
                OR (member_type IN ('staff', 'guardian', 'student') AND organization_id IS NOT NULL AND school_id IS NOT NULL)
            )
        SQL);

        // memberships: a person sees their own, in every organization, so that they
        // can be listed at sign-in. A tenant sees and manages only its own; writes
        // never reach outside it.
        $inTenant = "organization_id = (SELECT app_org()) AND (school_id = (SELECT app_school()) OR (SELECT app_scope()) = 'organization')";

        DB::statement('ALTER TABLE memberships ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE memberships FORCE ROW LEVEL SECURITY');
        // Reading also shows a school its organization's own organization-level members
        // (the group admins), so their names appear in the school's records and logs.
        DB::statement("CREATE POLICY memberships_read ON memberships FOR SELECT USING (
            user_id = (SELECT app_user())
            OR ({$inTenant})
            OR (organization_id = (SELECT app_org()) AND school_id IS NULL AND member_type = 'organization')
        )");
        DB::statement("CREATE POLICY memberships_insert ON memberships FOR INSERT WITH CHECK ({$inTenant})");
        DB::statement("CREATE POLICY memberships_update ON memberships FOR UPDATE USING ({$inTenant}) WITH CHECK ({$inTenant})");
        DB::statement("CREATE POLICY memberships_delete ON memberships FOR DELETE USING ({$inTenant})");

        // users: yourself, and anyone who is a member of the organization you are in.
        DB::statement('ALTER TABLE users ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE users FORCE ROW LEVEL SECURITY');
        DB::statement(<<<'SQL'
            CREATE POLICY users_read ON users FOR SELECT USING (
                id = (SELECT app_user())
                OR EXISTS (
                    SELECT 1 FROM memberships m
                    WHERE m.user_id = users.id AND m.organization_id = (SELECT app_org())
                )
            )
        SQL);

        // Secrets never leave through the application role, even for visible rows.
        $app = config('tenancy.roles.app');
        DB::statement("REVOKE SELECT ON users FROM {$app}");
        DB::statement("GRANT SELECT (id, ulid, name, mobile, email, locale, status, last_login_at, created_at, updated_at) ON users TO {$app}");
    }

    public function down(): void
    {
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('users');
    }
};
