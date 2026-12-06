<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Subjects, and the subjects of each class in a year (decision 85, part C). School tables.
| Nothing is deleted: a subject is archived; a subject taken off a class is archived on that
| class and comes back if added again. Nothing in a closed year changes.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('subjects', function (Blueprint $table) {
            $table->string('name', 80);
            // The name in the school's regional language, for report cards and certificates.
            $table->string('name_local', 80)->nullable();
            $table->string('code', 10)->nullable();
            // The board's own code, such as CBSE 184 for English Language and Literature.
            $table->string('board_code', 10)->nullable();
            $table->string('kind', 20);
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE subjects ADD CONSTRAINT subjects_kind_check CHECK (kind IN ('scholastic', 'co_scholastic', 'language', 'activity'))");
        DB::statement('CREATE UNIQUE INDEX subjects_name_unique ON subjects (school_id, lower(name)) WHERE archived_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX subjects_code_unique ON subjects (school_id, lower(code)) WHERE archived_at IS NULL AND code IS NOT NULL');

        TenantSchema::tenantTable('class_subjects', function (Blueprint $table) {
            $table->unsignedBigInteger('academic_year_id');
            $table->foreign(['school_id', 'academic_year_id'])->references(['school_id', 'id'])->on('academic_years');
            $table->unsignedBigInteger('school_class_id');
            $table->foreign(['school_id', 'school_class_id'])->references(['school_id', 'id'])->on('school_classes');
            // Null: the whole class takes it. A stream: only that stream's sections, in addition.
            $table->unsignedBigInteger('stream_id')->nullable();
            $table->foreign(['school_id', 'stream_id'])->references(['school_id', 'id'])->on('streams');
            $table->unsignedBigInteger('subject_id');
            $table->foreign(['school_id', 'subject_id'])->references(['school_id', 'id'])->on('subjects');
            // Subjects sharing a group name are a choice: each student takes one of them.
            $table->string('elective_group', 50)->nullable();
            $table->unsignedSmallInteger('periods_per_week')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
            $table->index(['school_id', 'academic_year_id', 'school_class_id']);
        });
        DB::statement('ALTER TABLE class_subjects ADD CONSTRAINT class_subjects_periods_check CHECK (periods_per_week IS NULL OR periods_per_week BETWEEN 1 AND 60)');
        // One row per subject of a class (and stream) in a year, archived or not, so taking it off and on again reuses it.
        DB::statement('CREATE UNIQUE INDEX class_subjects_unique ON class_subjects (academic_year_id, school_class_id, coalesce(stream_id, 0), subject_id)');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION class_subjects_guard() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF NEW.academic_year_id <> OLD.academic_year_id OR NEW.school_class_id <> OLD.school_class_id
                        OR NEW.stream_id IS DISTINCT FROM OLD.stream_id OR NEW.subject_id <> OLD.subject_id THEN
                        RAISE EXCEPTION 'A class subject keeps its year, class, stream and subject' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                IF (SELECT status FROM academic_years WHERE id = NEW.academic_year_id) = 'closed' THEN
                    RAISE EXCEPTION 'The subjects of a closed academic year cannot be changed' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$
        SQL);
        DB::statement('CREATE TRIGGER class_subjects_guard BEFORE INSERT OR UPDATE ON class_subjects FOR EACH ROW EXECUTE FUNCTION class_subjects_guard()');

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON subjects, class_subjects FROM {$app}");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS class_subjects');
        DB::statement('DROP FUNCTION IF EXISTS class_subjects_guard()');
        DB::statement('DROP TABLE IF EXISTS subjects');
    }
};
