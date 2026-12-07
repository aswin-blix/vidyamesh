<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Promotion into the next academic year (decision 108, Phase 2 M5 part C; document 09, Section 4).
| A section's students are promoted, kept back or passed out in one batch: each gets a new
| enrollment in the next year, linked from the one they had, which keeps its class, section and
| roll number and is only marked promoted, detained or completed. A batch can be taken back
| until the new enrollments are used; then the new ones are cancelled, never deleted, so an
| enrollment per student and year counts only among those not cancelled.
*/
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE student_enrollments DROP CONSTRAINT student_enrollments_status_check');
        DB::statement("ALTER TABLE student_enrollments ADD CONSTRAINT student_enrollments_status_check CHECK (status IN ('enrolled', 'promoted', 'detained', 'completed', 'withdrawn', 'transferred_out', 'cancelled'))");
        Schema::table('student_enrollments', function (Blueprint $table) {
            $table->dropUnique(['student_id', 'academic_year_id']);
            $table->unsignedBigInteger('promoted_to_enrollment_id')->nullable();
            $table->foreign(['school_id', 'promoted_to_enrollment_id'])->references(['school_id', 'id'])->on('student_enrollments');
        });
        DB::statement("CREATE UNIQUE INDEX student_enrollments_one_per_year ON student_enrollments (student_id, academic_year_id) WHERE status <> 'cancelled'");

        TenantSchema::tenantTable('promotion_batches', function (Blueprint $table) {
            $table->unsignedBigInteger('section_id');
            $table->foreign(['school_id', 'section_id'])->references(['school_id', 'id'])->on('sections');
            $table->unsignedBigInteger('from_year_id');
            $table->foreign(['school_id', 'from_year_id'])->references(['school_id', 'id'])->on('academic_years');
            $table->unsignedBigInteger('to_year_id');
            $table->foreign(['school_id', 'to_year_id'])->references(['school_id', 'id'])->on('academic_years');
            $table->unsignedBigInteger('done_by');
            $table->timestampTz('undone_at')->nullable();
            $table->unsignedBigInteger('undone_by')->nullable();
            $table->string('undo_reason', 300)->nullable();
            $table->timestampsTz();
            $table->index(['school_id', 'section_id']);
        });
        TenantSchema::tenantTable('promotion_decisions', function (Blueprint $table) {
            $table->unsignedBigInteger('promotion_batch_id');
            $table->foreign(['school_id', 'promotion_batch_id'])->references(['school_id', 'id'])->on('promotion_batches');
            $table->unsignedBigInteger('from_enrollment_id');
            $table->foreign(['school_id', 'from_enrollment_id'])->references(['school_id', 'id'])->on('student_enrollments');
            $table->string('decision', 12);
            $table->unsignedBigInteger('to_enrollment_id')->nullable();
            $table->foreign(['school_id', 'to_enrollment_id'])->references(['school_id', 'id'])->on('student_enrollments');
            $table->timestampsTz();
            $table->index(['school_id', 'promotion_batch_id']);
        });
        DB::statement("ALTER TABLE promotion_decisions ADD CONSTRAINT promotion_decisions_decision_check CHECK ((decision IN ('promote', 'detain') AND to_enrollment_id IS NOT NULL) OR (decision = 'complete' AND to_enrollment_id IS NULL))");
        TenantSchema::appendOnly('promotion_decisions');

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON promotion_batches FROM {$app}");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS promotion_decisions');
        DB::statement('DROP TABLE IF EXISTS promotion_batches');
        DB::statement('DROP INDEX IF EXISTS student_enrollments_one_per_year');
        Schema::table('student_enrollments', function (Blueprint $table) {
            $table->dropForeign(['school_id', 'promoted_to_enrollment_id']);
            $table->dropColumn('promoted_to_enrollment_id');
            $table->unique(['student_id', 'academic_year_id']);
        });
        DB::statement('ALTER TABLE student_enrollments DROP CONSTRAINT student_enrollments_status_check');
        DB::statement("ALTER TABLE student_enrollments ADD CONSTRAINT student_enrollments_status_check CHECK (status IN ('enrolled', 'promoted', 'detained', 'withdrawn', 'transferred_out', 'cancelled'))");
    }
};
