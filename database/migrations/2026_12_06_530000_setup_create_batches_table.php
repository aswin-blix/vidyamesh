<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Batches of each academic year (decision 85, part D): groups that cut across sections, such as
| a Hindi language group or a JEE foundation batch. A school table. A batch keeps its year;
| nothing in a closed year changes; batches are archived, never deleted. Members come with
| enrollments (Phase 2 M2) and the teacher with staff (M3).
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('batches', function (Blueprint $table) {
            $table->unsignedBigInteger('academic_year_id');
            $table->foreign(['school_id', 'academic_year_id'])->references(['school_id', 'id'])->on('academic_years');
            $table->string('name', 80);
            $table->string('kind', 20);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->foreign(['school_id', 'subject_id'])->references(['school_id', 'id'])->on('subjects');
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
            $table->index(['school_id', 'academic_year_id']);
        });
        DB::statement("ALTER TABLE batches ADD CONSTRAINT batches_kind_check CHECK (kind IN ('language', 'elective', 'club', 'remedial', 'foundation'))");
        // A language or elective batch is of a subject.
        DB::statement("ALTER TABLE batches ADD CONSTRAINT batches_subject_check CHECK (kind NOT IN ('language', 'elective') OR subject_id IS NOT NULL)");
        DB::statement('CREATE UNIQUE INDEX batches_name_unique ON batches (academic_year_id, lower(name)) WHERE archived_at IS NULL');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION batches_guard() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'UPDATE' AND NEW.academic_year_id <> OLD.academic_year_id THEN
                    RAISE EXCEPTION 'A batch keeps its academic year' USING ERRCODE = 'check_violation';
                END IF;
                IF (SELECT status FROM academic_years WHERE id = NEW.academic_year_id) = 'closed' THEN
                    RAISE EXCEPTION 'The batches of a closed academic year cannot be changed' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$
        SQL);
        DB::statement('CREATE TRIGGER batches_guard BEFORE INSERT OR UPDATE ON batches FOR EACH ROW EXECUTE FUNCTION batches_guard()');

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON batches FROM {$app}");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS batches');
        DB::statement('DROP FUNCTION IF EXISTS batches_guard()');
    }
};
