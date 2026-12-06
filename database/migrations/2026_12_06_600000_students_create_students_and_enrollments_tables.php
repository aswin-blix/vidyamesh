<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Students and their enrollment in each academic year (decision 90, part A). School tables.
| A student has one row per school for their whole time there; class and section are read
| from the enrollment of a year, never from the student row. Neither is ever deleted, and
| nothing in a closed year's enrollments changes. Roll number and house (part B), the family
| (part C) and the full Aadhaar number (part D) come in their own migrations.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('students', function (Blueprint $table) {
            $table->string('admission_no', 40);
            $table->date('admission_date');
            $table->unsignedBigInteger('admitted_class_id');
            $table->foreign(['school_id', 'admitted_class_id'])->references(['school_id', 'id'])->on('school_classes');
            $table->string('full_name', 150);
            $table->string('name_local', 150)->nullable();
            $table->date('date_of_birth');
            $table->string('gender', 12);
            $table->string('blood_group', 3)->nullable();
            $table->string('category', 8)->nullable();
            $table->string('religion', 12)->nullable();
            $table->string('community', 60)->nullable();
            $table->string('mother_tongue', 40)->nullable();
            $table->string('nationality', 40)->default('Indian');
            $table->char('aadhaar_last4', 4)->nullable();
            $table->char('apaar_id', 12)->nullable();
            $table->char('pen', 11)->nullable();
            $table->string('state_student_id', 30)->nullable();
            $table->boolean('is_rte')->default(false);
            $table->string('cwsn_type', 30)->nullable();
            $table->boolean('is_minority')->default(false);
            $table->boolean('is_bpl')->default(false);
            $table->boolean('is_single_girl_child')->default(false);
            $table->foreignId('photo_file_id')->nullable()->constrained('files');
            $table->jsonb('address')->nullable();
            $table->jsonb('previous_school')->nullable();
            $table->string('status', 12)->default('active');
            $table->jsonb('custom_fields')->nullable();
            $table->timestampsTz();
            $table->index(['school_id', 'full_name']);
        });

        DB::statement('CREATE UNIQUE INDEX students_admission_no_unique ON students (school_id, lower(admission_no))');
        DB::statement('CREATE UNIQUE INDEX students_apaar_unique ON students (school_id, apaar_id) WHERE apaar_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX students_pen_unique ON students (school_id, pen) WHERE pen IS NOT NULL');
        DB::statement("ALTER TABLE students ADD CONSTRAINT students_gender_check CHECK (gender IN ('male', 'female', 'transgender'))");
        DB::statement("ALTER TABLE students ADD CONSTRAINT students_blood_group_check CHECK (blood_group IN ('A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'))");
        DB::statement("ALTER TABLE students ADD CONSTRAINT students_category_check CHECK (category IN ('general', 'obc', 'sc', 'st', 'ews'))");
        DB::statement("ALTER TABLE students ADD CONSTRAINT students_religion_check CHECK (religion IN ('hindu', 'muslim', 'christian', 'sikh', 'buddhist', 'jain', 'parsi', 'other'))");
        DB::statement("ALTER TABLE students ADD CONSTRAINT students_status_check CHECK (status IN ('active', 'withdrawn', 'struck_off', 'transferred', 'alumni'))");
        DB::statement("ALTER TABLE students ADD CONSTRAINT students_aadhaar_last4_check CHECK (aadhaar_last4 ~ '^[0-9]{4}$')");
        DB::statement("ALTER TABLE students ADD CONSTRAINT students_apaar_check CHECK (apaar_id ~ '^[0-9]{12}$')");
        DB::statement("ALTER TABLE students ADD CONSTRAINT students_pen_check CHECK (pen ~ '^[0-9]{11}$')");
        DB::statement('ALTER TABLE students ADD CONSTRAINT students_birth_check CHECK (date_of_birth < admission_date)');

        TenantSchema::tenantTable('student_enrollments', function (Blueprint $table) {
            $table->unsignedBigInteger('student_id');
            $table->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('students');
            $table->unsignedBigInteger('academic_year_id');
            $table->foreign(['school_id', 'academic_year_id'])->references(['school_id', 'id'])->on('academic_years');
            $table->unsignedBigInteger('school_class_id');
            $table->foreign(['school_id', 'school_class_id'])->references(['school_id', 'id'])->on('school_classes');
            $table->unsignedBigInteger('section_id');
            $table->foreign(['school_id', 'section_id'])->references(['school_id', 'id'])->on('sections');
            $table->unsignedBigInteger('stream_id')->nullable();
            $table->foreign(['school_id', 'stream_id'])->references(['school_id', 'id'])->on('streams');
            $table->string('status', 16)->default('enrolled');
            $table->date('joined_on');
            $table->date('left_on')->nullable();
            $table->timestampsTz();
            $table->unique(['student_id', 'academic_year_id']);
            $table->index(['school_id', 'academic_year_id', 'section_id']);
        });

        DB::statement("ALTER TABLE student_enrollments ADD CONSTRAINT student_enrollments_status_check CHECK (status IN ('enrolled', 'promoted', 'detained', 'withdrawn', 'transferred_out'))");
        DB::statement('ALTER TABLE student_enrollments ADD CONSTRAINT student_enrollments_dates_check CHECK (left_on IS NULL OR left_on >= joined_on)');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION student_enrollments_guard() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                s sections%ROWTYPE;
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF NEW.student_id <> OLD.student_id OR NEW.academic_year_id <> OLD.academic_year_id THEN
                        RAISE EXCEPTION 'An enrollment keeps its student and academic year' USING ERRCODE = 'check_violation';
                    END IF;
                    IF (SELECT status FROM academic_years WHERE id = OLD.academic_year_id) = 'closed' THEN
                        RAISE EXCEPTION 'The enrollments of a closed academic year cannot be changed' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                IF (SELECT status FROM academic_years WHERE id = NEW.academic_year_id) = 'closed' THEN
                    RAISE EXCEPTION 'The enrollments of a closed academic year cannot be changed' USING ERRCODE = 'check_violation';
                END IF;
                SELECT * INTO s FROM sections WHERE id = NEW.section_id;
                IF s.academic_year_id <> NEW.academic_year_id OR s.school_class_id <> NEW.school_class_id
                    OR coalesce(s.stream_id, 0) <> coalesce(NEW.stream_id, 0) THEN
                    RAISE EXCEPTION 'An enrollment is in a section of its own year, class and stream' USING ERRCODE = 'check_violation';
                END IF;
                IF s.archived_at IS NOT NULL AND (TG_OP = 'INSERT' OR NEW.section_id <> OLD.section_id) THEN
                    RAISE EXCEPTION 'No student is placed in an archived section' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$
        SQL);
        DB::statement('CREATE TRIGGER student_enrollments_guard BEFORE INSERT OR UPDATE ON student_enrollments FOR EACH ROW EXECUTE FUNCTION student_enrollments_guard()');

        // A section with students in it is not archived (decision 86). The message is matched by ArchiveSection.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION sections_students_guard() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.archived_at IS NULL AND NEW.archived_at IS NOT NULL
                    AND EXISTS (SELECT 1 FROM student_enrollments WHERE section_id = NEW.id AND status = 'enrolled') THEN
                    RAISE EXCEPTION 'sections_have_students: a section with students cannot be archived' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$
        SQL);
        DB::statement('CREATE TRIGGER sections_students_guard BEFORE UPDATE ON sections FOR EACH ROW EXECUTE FUNCTION sections_students_guard()');

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON students FROM {$app}");
        DB::statement("REVOKE DELETE, TRUNCATE ON student_enrollments FROM {$app}");
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS sections_students_guard ON sections');
        DB::statement('DROP FUNCTION IF EXISTS sections_students_guard()');
        DB::statement('DROP TABLE IF EXISTS student_enrollments');
        DB::statement('DROP FUNCTION IF EXISTS student_enrollments_guard()');
        DB::statement('DROP TABLE IF EXISTS students');
    }
};
