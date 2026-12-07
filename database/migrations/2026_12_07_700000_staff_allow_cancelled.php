<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| A staff record taken back, as when an import is rolled back (decision 105, Phase 2 M4 part B).
| Staff are never deleted: the record is marked cancelled and every list leaves it out. The
| employee number and PAN are unique only among records not cancelled, so a corrected file
| can be imported again.
*/
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE staff DROP CONSTRAINT staff_status_check');
        DB::statement("ALTER TABLE staff ADD CONSTRAINT staff_status_check CHECK (status IN ('active', 'relieved', 'cancelled'))");
        DB::statement('ALTER TABLE staff DROP CONSTRAINT staff_relieved_check');
        DB::statement("ALTER TABLE staff ADD CONSTRAINT staff_relieved_check CHECK ((status = 'relieved') = (relieved_on IS NOT NULL) AND (relieved_on IS NULL) = (relieving_reason IS NULL))");
        DB::statement('DROP INDEX staff_employee_code_unique');
        DB::statement("CREATE UNIQUE INDEX staff_employee_code_unique ON staff (school_id, lower(employee_code)) WHERE status <> 'cancelled'");
        DB::statement('DROP INDEX staff_pan_unique');
        DB::statement("CREATE UNIQUE INDEX staff_pan_unique ON staff (school_id, pan_hash) WHERE pan_hash IS NOT NULL AND status <> 'cancelled'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX staff_pan_unique');
        DB::statement('CREATE UNIQUE INDEX staff_pan_unique ON staff (school_id, pan_hash) WHERE pan_hash IS NOT NULL');
        DB::statement('DROP INDEX staff_employee_code_unique');
        DB::statement('CREATE UNIQUE INDEX staff_employee_code_unique ON staff (school_id, lower(employee_code))');
        DB::statement('ALTER TABLE staff DROP CONSTRAINT staff_status_check');
        DB::statement("ALTER TABLE staff ADD CONSTRAINT staff_status_check CHECK (status IN ('active', 'relieved'))");
    }
};
