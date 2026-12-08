<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Opening fee balances (decision 119, Phase 4a M3 part D): what a student owed when the school
| moved to Vidyamesh, from its old registers, imported and raised as dues (`source = opening`) of
| the student's current year. Each row is what was imported, never changed or deleted; taking an
| import back cancels the due.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('fee_opening_balances', function (Blueprint $table) {
            $table->unsignedBigInteger('student_enrollment_id');
            $table->foreign(['school_id', 'student_enrollment_id'])->references(['school_id', 'id'])->on('student_enrollments');
            $table->unsignedBigInteger('fee_head_id');
            $table->foreign(['school_id', 'fee_head_id'])->references(['school_id', 'id'])->on('fee_heads');
            $table->string('label', 60);
            $table->decimal('amount', 14, 2);
            $table->date('due_on');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestampTz('created_at');
            $table->index('student_enrollment_id');
        });
        DB::statement('ALTER TABLE fee_opening_balances ADD CONSTRAINT fee_opening_balances_amount_check CHECK (amount > 0)');
        DB::statement('REVOKE UPDATE, DELETE, TRUNCATE ON fee_opening_balances FROM '.config('tenancy.roles.app'));
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS fee_opening_balances');
    }
};
