<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| The rest of each year's enrollment (decision 92, Phase 2 M2 part B): the roll number and house on
| the enrollment, each student's subject choices, batch members and the enrollment's history.
| School tables. Nothing in a closed year changes; the history is never changed or deleted.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_enrollments', function (Blueprint $table) {
            $table->unsignedSmallInteger('roll_no')->nullable()->after('stream_id');
            $table->unsignedBigInteger('house_id')->nullable()->after('roll_no');
            $table->foreign(['school_id', 'house_id'])->references(['school_id', 'id'])->on('houses');
        });
        DB::statement('ALTER TABLE student_enrollments ADD CONSTRAINT student_enrollments_roll_check CHECK (roll_no IS NULL OR roll_no BETWEEN 1 AND 999)');
        // Numbering a section again first empties its roll numbers, so this need not be deferred.
        DB::statement("CREATE UNIQUE INDEX student_enrollments_roll_unique ON student_enrollments (section_id, roll_no) WHERE roll_no IS NOT NULL AND status = 'enrolled'");

        TenantSchema::tenantTable('enrollment_subjects', function (Blueprint $table) {
            $table->unsignedBigInteger('student_enrollment_id');
            $table->foreign(['school_id', 'student_enrollment_id'])->references(['school_id', 'id'])->on('student_enrollments');
            $table->string('group_key', 50);
            $table->unsignedBigInteger('subject_id');
            $table->foreign(['school_id', 'subject_id'])->references(['school_id', 'id'])->on('subjects');
            $table->timestampsTz();
            $table->unique(['student_enrollment_id', 'group_key']);
            $table->index(['school_id', 'subject_id']);
        });

        TenantSchema::tenantTable('batch_students', function (Blueprint $table) {
            $table->unsignedBigInteger('batch_id');
            $table->foreign(['school_id', 'batch_id'])->references(['school_id', 'id'])->on('batches');
            $table->unsignedBigInteger('student_enrollment_id');
            $table->foreign(['school_id', 'student_enrollment_id'])->references(['school_id', 'id'])->on('student_enrollments');
            $table->timestampsTz();
            $table->unique(['batch_id', 'student_enrollment_id']);
            $table->index(['school_id', 'student_enrollment_id']);
        });

        TenantSchema::tenantTable('enrollment_events', function (Blueprint $table) {
            $table->unsignedBigInteger('student_enrollment_id');
            $table->foreign(['school_id', 'student_enrollment_id'])->references(['school_id', 'id'])->on('student_enrollments');
            $table->string('kind', 20);
            $table->string('from_value', 200)->nullable();
            $table->string('to_value', 200)->nullable();
            $table->date('effective_on');
            $table->string('reason', 300)->nullable();
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->timestampTz('created_at');
            $table->index(['school_id', 'student_enrollment_id']);
        });
        DB::statement("ALTER TABLE enrollment_events ADD CONSTRAINT enrollment_events_kind_check CHECK (kind IN ('section_change', 'stream_change', 'roll_change', 'house_change', 'subject_change', 'batch_joined', 'batch_left'))");

        // Choices and members: of an enrollment of the same year as the batch, and never in a closed year.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION enrollment_details_guard() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                row_enrollment bigint := CASE WHEN TG_OP = 'DELETE' THEN OLD.student_enrollment_id ELSE NEW.student_enrollment_id END;
                year_id bigint;
            BEGIN
                SELECT academic_year_id INTO year_id FROM student_enrollments WHERE id = row_enrollment;
                IF TG_OP = 'UPDATE' AND NEW.student_enrollment_id <> OLD.student_enrollment_id THEN
                    RAISE EXCEPTION 'A row keeps its enrollment' USING ERRCODE = 'check_violation';
                END IF;
                IF (SELECT status FROM academic_years WHERE id = year_id) = 'closed' THEN
                    RAISE EXCEPTION 'The enrollments of a closed academic year cannot be changed' USING ERRCODE = 'check_violation';
                END IF;
                -- Nested: PL/pgSQL does not stop at the first false condition, and NEW has no batch_id elsewhere.
                IF TG_TABLE_NAME = 'batch_students' AND TG_OP <> 'DELETE' THEN
                    IF (SELECT academic_year_id FROM batches WHERE id = NEW.batch_id) <> year_id THEN
                        RAISE EXCEPTION 'A batch takes students of its own academic year' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
            END;
            $$
        SQL);
        DB::statement('CREATE TRIGGER enrollment_subjects_guard BEFORE INSERT OR UPDATE OR DELETE ON enrollment_subjects FOR EACH ROW EXECUTE FUNCTION enrollment_details_guard()');
        DB::statement('CREATE TRIGGER batch_students_guard BEFORE INSERT OR UPDATE OR DELETE ON batch_students FOR EACH ROW EXECUTE FUNCTION enrollment_details_guard()');

        TenantSchema::appendOnly('enrollment_events');
        $app = config('tenancy.roles.app');
        DB::statement("REVOKE TRUNCATE ON enrollment_subjects, batch_students FROM {$app}");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS enrollment_events');
        DB::statement('DROP TABLE IF EXISTS batch_students');
        DB::statement('DROP TABLE IF EXISTS enrollment_subjects');
        DB::statement('DROP FUNCTION IF EXISTS enrollment_details_guard()');
        DB::statement('DROP INDEX IF EXISTS student_enrollments_roll_unique');
        DB::statement('ALTER TABLE student_enrollments DROP CONSTRAINT IF EXISTS student_enrollments_roll_check');
        Schema::table('student_enrollments', function (Blueprint $table) {
            $table->dropForeign(['school_id', 'house_id']);
            $table->dropColumn(['roll_no', 'house_id']);
        });
    }
};
