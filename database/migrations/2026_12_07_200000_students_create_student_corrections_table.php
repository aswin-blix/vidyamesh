<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Corrections to a student's name, date of birth and category, which the Principal approves
| (decision 98, Phase 2 M2 part E2; document 08, Section 4). A school table. `changes` holds each
| field's value before and the value asked for; the student changes only when it is approved.
| One correction waits per student at a time. Never deleted.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('student_corrections', function (Blueprint $table) {
            $table->unsignedBigInteger('student_id');
            $table->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('students');
            $table->jsonb('changes');
            $table->string('reason', 300);
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('requested_by');
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->index(['school_id', 'student_id']);
        });
        DB::statement("ALTER TABLE student_corrections ADD CONSTRAINT student_corrections_status_check CHECK (status IN ('pending', 'approved', 'rejected', 'cancelled', 'expired'))");
        DB::statement("CREATE UNIQUE INDEX student_corrections_one_pending ON student_corrections (school_id, student_id) WHERE status = 'pending'");

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON student_corrections FROM {$app}");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS student_corrections');
    }
};
