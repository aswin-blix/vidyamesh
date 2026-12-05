<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * audit_logs: who did what, when, and what it looked like before (docs/architecture/11, section 10).
 *
 * Partitioned by month and append-only: the application role may add and read rows, never
 * change or remove them, and neither may the platform role.
 *
 * A row belongs to a school, to an organization (school_id empty), or to the platform
 * (both empty). Each scope reads and writes only its own rows; an organization also reads
 * its schools' rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::partitionedByMonth('audit_logs', 'occurred_at', <<<'SQL'
            id bigint GENERATED ALWAYS AS IDENTITY,
            ulid char(26) NOT NULL,
            organization_id bigint REFERENCES organizations (id),
            school_id bigint,
            user_id bigint REFERENCES users (id),
            impersonator_id bigint REFERENCES users (id),
            event varchar(80) NOT NULL,
            subject_type varchar(60),
            subject_id bigint,
            subject_label varchar(255),
            old_values jsonb,
            new_values jsonb,
            reason text,
            ip varchar(45),
            request_id varchar(64),
            occurred_at timestamptz NOT NULL DEFAULT now(),
            PRIMARY KEY (id, occurred_at),
            FOREIGN KEY (organization_id, school_id) REFERENCES schools (organization_id, id),
            CHECK (school_id IS NULL OR organization_id IS NOT NULL)
        SQL);

        DB::statement('CREATE INDEX audit_logs_scope ON audit_logs (organization_id, school_id, occurred_at DESC)');
        DB::statement('CREATE INDEX audit_logs_subject ON audit_logs (subject_type, subject_id, occurred_at DESC)');
        DB::statement('CREATE INDEX audit_logs_user ON audit_logs (user_id, occurred_at DESC)');
        DB::statement('CREATE INDEX audit_logs_ulid ON audit_logs (ulid)');

        $read = <<<'SQL'
            (organization_id IS NULL AND (SELECT app_scope()) = 'platform')
            OR (organization_id = (SELECT app_org())
                AND (school_id = (SELECT app_school()) OR (SELECT app_scope()) = 'organization'))
        SQL;

        // Written only into the scope the request is in.
        $write = <<<'SQL'
            (organization_id IS NULL AND school_id IS NULL AND (SELECT app_scope()) = 'platform')
            OR (organization_id = (SELECT app_org()) AND (
                ((SELECT app_scope()) = 'school' AND school_id = (SELECT app_school()))
                OR ((SELECT app_scope()) = 'organization' AND school_id IS NULL)))
        SQL;

        DB::statement('ALTER TABLE audit_logs ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE audit_logs FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY audit_logs_read ON audit_logs FOR SELECT USING ({$read})");
        DB::statement("CREATE POLICY audit_logs_insert ON audit_logs FOR INSERT WITH CHECK ({$write})");

        TenantSchema::appendOnly('audit_logs');
        $platform = config('tenancy.roles.platform');
        DB::statement("REVOKE UPDATE, DELETE, TRUNCATE ON audit_logs FROM {$platform}");
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
