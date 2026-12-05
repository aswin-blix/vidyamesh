<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Roles and permissions (docs/architecture/03, section 8; decisions 43 to 46).
 *
 * permissions       the catalogue, synced from the permissions.php files. Read-only for the application.
 * roles             one row per role per scope: the platform's, an organization's, or a school's.
 * role_permissions  what each role may do.
 * role_assignments  which membership holds which role. Role and membership must share a scope.
 */
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::platformTable('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('module', 50);
            $table->boolean('is_sensitive')->default(false);
            // The scope levels at which a role may include it.
            $table->jsonb('levels');
            $table->timestampsTz();
        });

        // Target for the composite key that ties an assignment to the membership's scope.
        DB::statement('CREATE UNIQUE INDEX memberships_id_scope_unique ON memberships (id, access_scope_id)');

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('access_scope_id')->constrained('access_scopes');
            // Filled from the access scope by a trigger; never set by application code.
            $table->string('level', 20);
            $table->foreignId('organization_id')->nullable()->constrained('organizations');
            $table->unsignedBigInteger('school_id')->nullable();
            $table->foreign(['organization_id', 'school_id'])->references(['organization_id', 'id'])->on('schools');
            // Set for a role copied from a template; null for a school's own role.
            $table->string('template_key', 50)->nullable();
            // The template's permissions when last copied. If the role still matches, a
            // later change to the template is applied to it (docs/architecture/08, section 10).
            $table->string('template_hash', 64)->nullable();
            $table->string('name', 100);
            $table->string('description', 255)->nullable();
            $table->boolean('requires_two_factor')->default(false);
            $table->timestampsTz();

            $table->index(['organization_id', 'school_id']);
        });

        DB::statement('CREATE UNIQUE INDEX roles_name_unique ON roles (access_scope_id, lower(name))');
        DB::statement('CREATE UNIQUE INDEX roles_template_unique ON roles (access_scope_id, template_key) WHERE template_key IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX roles_id_scope_unique ON roles (id, access_scope_id)');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION roles_fill_scope() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                SELECT s.level, s.organization_id, s.school_id
                  INTO NEW.level, NEW.organization_id, NEW.school_id
                  FROM access_scopes s WHERE s.id = NEW.access_scope_id;
                IF NOT FOUND THEN
                    RAISE EXCEPTION 'Unknown access scope %', NEW.access_scope_id;
                END IF;
                RETURN NEW;
            END $$
        SQL);
        DB::statement('CREATE TRIGGER roles_fill_scope BEFORE INSERT OR UPDATE ON roles FOR EACH ROW EXECUTE FUNCTION roles_fill_scope()');

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions');
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('role_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('membership_id');
            $table->foreignId('access_scope_id')->constrained('access_scopes');
            $table->foreignId('assigned_by')->nullable()->constrained('users');
            $table->timestampsTz();

            $table->foreign(['role_id', 'access_scope_id'])->references(['id', 'access_scope_id'])->on('roles')->cascadeOnDelete();
            $table->foreign(['membership_id', 'access_scope_id'])->references(['id', 'access_scope_id'])->on('memberships')->cascadeOnDelete();
            $table->unique(['role_id', 'membership_id']);
            $table->index('membership_id');
        });

        $this->policies();
    }

    private function policies(): void
    {
        // Reading: the platform sees platform roles on the admin host; a school sees its own
        // roles and its organization's; an organization sees its own and all its schools'.
        $read = <<<'SQL'
            (level = 'platform' AND (SELECT app_scope()) = 'platform')
            OR (organization_id = (SELECT app_org())
                AND (school_id IS NULL OR school_id = (SELECT app_school()) OR (SELECT app_scope()) = 'organization'))
        SQL;

        // Writing: a school changes only its own roles, an organization only its organization-level
        // roles. Platform roles are changed only through the console (decision 46).
        $write = fn (string $alias = '') => <<<SQL
            {$alias}organization_id = (SELECT app_org()) AND (
                ((SELECT app_scope()) = 'school' AND {$alias}school_id = (SELECT app_school()))
                OR ((SELECT app_scope()) = 'organization' AND {$alias}school_id IS NULL))
        SQL;

        foreach (['roles', 'role_permissions', 'role_assignments'] as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
        }

        DB::statement("CREATE POLICY roles_read ON roles FOR SELECT USING ({$read})");
        DB::statement("CREATE POLICY roles_insert ON roles FOR INSERT WITH CHECK ({$write()})");
        DB::statement("CREATE POLICY roles_update ON roles FOR UPDATE USING ({$write()}) WITH CHECK ({$write()})");
        DB::statement("CREATE POLICY roles_delete ON roles FOR DELETE USING ({$write()})");

        // The join tables follow their role. Rows are added and removed, never changed.
        $app = (string) config('tenancy.roles.app');
        $roleVisible = 'EXISTS (SELECT 1 FROM roles r WHERE r.id = %s.role_id)';
        $roleWritable = "EXISTS (SELECT 1 FROM roles r WHERE r.id = %s.role_id AND {$write('r.')})";

        foreach (['role_permissions', 'role_assignments'] as $table) {
            DB::statement("REVOKE UPDATE, TRUNCATE ON {$table} FROM {$app}");
            DB::statement("CREATE POLICY {$table}_insert ON {$table} FOR INSERT WITH CHECK (".sprintf($roleWritable, $table).')');
            DB::statement("CREATE POLICY {$table}_delete ON {$table} FOR DELETE USING (".sprintf($roleWritable, $table).')');
        }

        DB::statement('CREATE POLICY role_permissions_read ON role_permissions FOR SELECT USING ('.sprintf($roleVisible, 'role_permissions').')');
        // An assignment is visible wherever its membership is: to the person themselves, and inside the tenant.
        DB::statement('CREATE POLICY role_assignments_read ON role_assignments FOR SELECT USING (
            EXISTS (SELECT 1 FROM memberships m WHERE m.id = role_assignments.membership_id)
        )');
    }

    public function down(): void
    {
        Schema::dropIfExists('role_assignments');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('roles');
        DB::statement('DROP FUNCTION IF EXISTS roles_fill_scope()');
        DB::statement('DROP INDEX IF EXISTS memberships_id_scope_unique');
        Schema::dropIfExists('permissions');
    }
};
