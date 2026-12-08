<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Each student's fees for a year (decision 113, Phase 4a M2 part C). A plan says that an
| approved fee structure applies to a student's enrollment, from a day and, once it no longer
| does, until a day. A plan is ended, never changed or deleted, so what a student was charged
| under can always be traced. Optional fee heads a student takes are their options.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('student_fee_plans', function (Blueprint $table) {
            $table->unsignedBigInteger('student_enrollment_id');
            $table->foreign(['school_id', 'student_enrollment_id'])->references(['school_id', 'id'])->on('student_enrollments');
            $table->unsignedBigInteger('fee_structure_id');
            $table->foreign(['school_id', 'fee_structure_id'])->references(['school_id', 'id'])->on('fee_structures');
            // joined: from the student's first day, part-year heads charged pro-rata;
            // moved: only installments that accrue on or after starts_on (forward only).
            $table->string('basis', 8);
            $table->date('starts_on');
            // The last day whose installments it charges; before starts_on, it charges nothing.
            $table->date('ends_on')->nullable();
            $table->timestampsTz();
            $table->index('student_enrollment_id');
            $table->index('fee_structure_id');
        });
        DB::statement("ALTER TABLE student_fee_plans ADD CONSTRAINT student_fee_plans_basis_check CHECK (basis IN ('joined', 'moved'))");
        DB::statement('ALTER TABLE student_fee_plans ADD CONSTRAINT student_fee_plans_dates_check CHECK (ends_on IS NULL OR ends_on >= starts_on - 1)');
        DB::statement('CREATE UNIQUE INDEX student_fee_plans_open_unique ON student_fee_plans (student_enrollment_id, fee_structure_id) WHERE ends_on IS NULL');

        TenantSchema::tenantTable('student_fee_options', function (Blueprint $table) {
            $table->unsignedBigInteger('student_enrollment_id');
            $table->foreign(['school_id', 'student_enrollment_id'])->references(['school_id', 'id'])->on('student_enrollments');
            $table->unsignedBigInteger('fee_head_id');
            $table->foreign(['school_id', 'fee_head_id'])->references(['school_id', 'id'])->on('fee_heads');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->timestampsTz();
            $table->unique(['student_enrollment_id', 'fee_head_id']);
        });
        DB::statement('ALTER TABLE student_fee_options ADD CONSTRAINT student_fee_options_dates_check CHECK (ends_on IS NULL OR ends_on >= starts_on)');

        DB::unprepared(<<<'SQL'
            -- A plan is for an approved structure of the enrollment's own year. Once made it is only
            -- ended, once: its student, structure, basis and first day never change.
            CREATE OR REPLACE FUNCTION student_fee_plans_rules() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF NOT EXISTS (
                        SELECT 1 FROM fee_structures s JOIN student_enrollments e ON e.academic_year_id = s.academic_year_id
                        WHERE s.id = NEW.fee_structure_id AND e.id = NEW.student_enrollment_id AND s.status = 'approved'
                    ) THEN
                        RAISE EXCEPTION 'fee_plan_structure' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF (NEW.student_enrollment_id, NEW.fee_structure_id, NEW.basis, NEW.starts_on)
                    IS DISTINCT FROM (OLD.student_enrollment_id, OLD.fee_structure_id, OLD.basis, OLD.starts_on)
                    OR (OLD.ends_on IS NOT NULL AND NEW.ends_on IS DISTINCT FROM OLD.ends_on) THEN
                    RAISE EXCEPTION 'fee_plan_final' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER student_fee_plans_rules BEFORE INSERT OR UPDATE ON student_fee_plans
                FOR EACH ROW EXECUTE FUNCTION student_fee_plans_rules();

            -- Only an optional fee head is taken or left.
            CREATE OR REPLACE FUNCTION student_fee_options_optional() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.fee_head_id IS DISTINCT FROM OLD.fee_head_id AND TG_OP = 'UPDATE' THEN
                    RAISE EXCEPTION 'fee_option_head_fixed' USING ERRCODE = 'check_violation';
                END IF;
                IF NOT EXISTS (SELECT 1 FROM fee_heads h WHERE h.id = NEW.fee_head_id AND h.is_optional) THEN
                    RAISE EXCEPTION 'fee_option_not_optional' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER student_fee_options_optional BEFORE INSERT OR UPDATE ON student_fee_options
                FOR EACH ROW EXECUTE FUNCTION student_fee_options_optional();
        SQL);

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON student_fee_plans FROM {$app}");
        DB::statement("REVOKE DELETE, TRUNCATE ON student_fee_options FROM {$app}");
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS student_fee_options;
            DROP TABLE IF EXISTS student_fee_plans;
            DROP FUNCTION IF EXISTS student_fee_plans_rules;
            DROP FUNCTION IF EXISTS student_fee_options_optional;
        SQL);
    }
};
