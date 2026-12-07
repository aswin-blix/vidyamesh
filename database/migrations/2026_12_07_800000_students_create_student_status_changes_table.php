<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| A student's leaving and coming back (decision 106, Phase 2 M5 part A): withdrawn, struck off,
| re-admitted, and later transferred with a TC. A school table that is only ever added to.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('student_status_changes', function (Blueprint $table) {
            $table->unsignedBigInteger('student_id');
            $table->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('students');
            $table->string('from_status', 12);
            $table->string('to_status', 12);
            $table->date('effective_on');
            $table->string('reason', 300);
            $table->unsignedBigInteger('changed_by');
            $table->unsignedBigInteger('approval_request_id')->nullable();
            $table->timestampsTz();
            $table->index(['school_id', 'student_id']);
        });
        DB::statement("ALTER TABLE student_status_changes ADD CONSTRAINT student_status_changes_status_check CHECK (from_status IN ('active', 'withdrawn', 'struck_off', 'transferred', 'alumni') AND to_status IN ('active', 'withdrawn', 'struck_off', 'transferred', 'alumni') AND from_status <> to_status)");
        TenantSchema::appendOnly('student_status_changes');
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS student_status_changes');
    }
};
