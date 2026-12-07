<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| A student whose admission is cancelled, as when an import is rolled back (decision 104, Phase 2
| M4). Students are never deleted (rule 7): the student and the enrollment are marked cancelled,
| and every list leaves them out. The admission number, APAAR ID and PEN are unique only among
| students not cancelled, so a corrected file can be imported again.
*/
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE students DROP CONSTRAINT students_status_check');
        DB::statement("ALTER TABLE students ADD CONSTRAINT students_status_check CHECK (status IN ('active', 'withdrawn', 'struck_off', 'transferred', 'alumni', 'cancelled'))");
        DB::statement('ALTER TABLE student_enrollments DROP CONSTRAINT student_enrollments_status_check');
        DB::statement("ALTER TABLE student_enrollments ADD CONSTRAINT student_enrollments_status_check CHECK (status IN ('enrolled', 'promoted', 'detained', 'withdrawn', 'transferred_out', 'cancelled'))");

        DB::statement('DROP INDEX students_admission_no_unique');
        DB::statement("CREATE UNIQUE INDEX students_admission_no_unique ON students (school_id, lower(admission_no)) WHERE status <> 'cancelled'");
        DB::statement('DROP INDEX students_apaar_unique');
        DB::statement("CREATE UNIQUE INDEX students_apaar_unique ON students (school_id, apaar_id) WHERE apaar_id IS NOT NULL AND status <> 'cancelled'");
        DB::statement('DROP INDEX students_pen_unique');
        DB::statement("CREATE UNIQUE INDEX students_pen_unique ON students (school_id, pen) WHERE pen IS NOT NULL AND status <> 'cancelled'");
        DB::statement('DROP INDEX IF EXISTS students_aadhaar_unique');
        DB::statement("CREATE UNIQUE INDEX students_aadhaar_unique ON students (school_id, aadhaar_no_hash) WHERE aadhaar_no_hash IS NOT NULL AND status <> 'cancelled'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX students_aadhaar_unique');
        DB::statement('CREATE UNIQUE INDEX students_aadhaar_unique ON students (school_id, aadhaar_no_hash) WHERE aadhaar_no_hash IS NOT NULL');
        DB::statement('DROP INDEX students_pen_unique');
        DB::statement('CREATE UNIQUE INDEX students_pen_unique ON students (school_id, pen) WHERE pen IS NOT NULL');
        DB::statement('DROP INDEX students_apaar_unique');
        DB::statement('CREATE UNIQUE INDEX students_apaar_unique ON students (school_id, apaar_id) WHERE apaar_id IS NOT NULL');
        DB::statement('DROP INDEX students_admission_no_unique');
        DB::statement('CREATE UNIQUE INDEX students_admission_no_unique ON students (school_id, lower(admission_no))');
        DB::statement('ALTER TABLE student_enrollments DROP CONSTRAINT student_enrollments_status_check');
        DB::statement("ALTER TABLE student_enrollments ADD CONSTRAINT student_enrollments_status_check CHECK (status IN ('enrolled', 'promoted', 'detained', 'withdrawn', 'transferred_out'))");
        DB::statement('ALTER TABLE students DROP CONSTRAINT students_status_check');
        DB::statement("ALTER TABLE students ADD CONSTRAINT students_status_check CHECK (status IN ('active', 'withdrawn', 'struck_off', 'transferred', 'alumni'))");
    }
};
