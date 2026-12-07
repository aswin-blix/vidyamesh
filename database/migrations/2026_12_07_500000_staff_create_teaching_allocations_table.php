<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Who teaches what in a year (decision 102, Phase 2 M3 part C). A school table owned by Staff:
| the class teacher of a section, the teacher of a subject in a section, and the teacher of a
| batch. A change ends the row and starts another, so the year keeps who taught when. One current
| row per section, per section and subject, and per batch. Nothing in a closed year changes.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('teaching_allocations', function (Blueprint $table) {
            $table->unsignedBigInteger('academic_year_id');
            $table->foreign(['school_id', 'academic_year_id'])->references(['school_id', 'id'])->on('academic_years');
            $table->string('kind', 16);
            $table->unsignedBigInteger('section_id')->nullable();
            $table->foreign(['school_id', 'section_id'])->references(['school_id', 'id'])->on('sections');
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->foreign(['school_id', 'subject_id'])->references(['school_id', 'id'])->on('subjects');
            $table->unsignedBigInteger('batch_id')->nullable();
            $table->foreign(['school_id', 'batch_id'])->references(['school_id', 'id'])->on('batches');
            $table->unsignedBigInteger('staff_id');
            $table->foreign(['school_id', 'staff_id'])->references(['school_id', 'id'])->on('staff');
            $table->timestampTz('ended_at')->nullable();
            $table->unsignedBigInteger('ended_by')->nullable();
            $table->timestampsTz();
            $table->index(['school_id', 'staff_id']);
            $table->index(['school_id', 'academic_year_id']);
        });
        DB::statement("ALTER TABLE teaching_allocations ADD CONSTRAINT teaching_allocations_kind_check CHECK (
            (kind = 'class_teacher' AND section_id IS NOT NULL AND subject_id IS NULL AND batch_id IS NULL)
            OR (kind = 'subject' AND section_id IS NOT NULL AND subject_id IS NOT NULL AND batch_id IS NULL)
            OR (kind = 'batch' AND section_id IS NULL AND subject_id IS NULL AND batch_id IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX teaching_allocations_class_teacher ON teaching_allocations (section_id) WHERE kind = 'class_teacher' AND ended_at IS NULL");
        DB::statement("CREATE UNIQUE INDEX teaching_allocations_subject ON teaching_allocations (section_id, subject_id) WHERE kind = 'subject' AND ended_at IS NULL");
        DB::statement("CREATE UNIQUE INDEX teaching_allocations_batch ON teaching_allocations (batch_id) WHERE kind = 'batch' AND ended_at IS NULL");

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION teaching_allocations_guard() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF OLD.ended_at IS NOT NULL THEN
                        RAISE EXCEPTION 'An ended allocation does not change' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.academic_year_id <> OLD.academic_year_id OR NEW.kind <> OLD.kind OR NEW.staff_id <> OLD.staff_id
                        OR NEW.section_id IS DISTINCT FROM OLD.section_id OR NEW.subject_id IS DISTINCT FROM OLD.subject_id
                        OR NEW.batch_id IS DISTINCT FROM OLD.batch_id THEN
                        RAISE EXCEPTION 'An allocation is ended, not changed' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                IF (SELECT status FROM academic_years WHERE id = NEW.academic_year_id) = 'closed' THEN
                    RAISE EXCEPTION 'Who taught in a closed academic year cannot be changed' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.section_id IS NOT NULL AND (SELECT academic_year_id FROM sections WHERE id = NEW.section_id) <> NEW.academic_year_id THEN
                    RAISE EXCEPTION 'The section is of another academic year' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.batch_id IS NOT NULL AND (SELECT academic_year_id FROM batches WHERE id = NEW.batch_id) <> NEW.academic_year_id THEN
                    RAISE EXCEPTION 'The batch is of another academic year' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$
        SQL);
        DB::statement('CREATE TRIGGER teaching_allocations_guard BEFORE INSERT OR UPDATE ON teaching_allocations FOR EACH ROW EXECUTE FUNCTION teaching_allocations_guard()');

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON teaching_allocations FROM {$app}");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS teaching_allocations');
        DB::statement('DROP FUNCTION IF EXISTS teaching_allocations_guard()');
    }
};
